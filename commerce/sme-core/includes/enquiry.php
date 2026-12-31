<?php
/**
 * Contact Form 7 integration. CF7 owns validation, submissions and mail.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Load a published CF7 form by ID.
 *
 * @param int $id Admin-selected post ID.
 */
function enquiry_form( int $id ): ?\WPCF7_ContactForm {
	if ( ! $id || ! class_exists( '\WPCF7_ContactForm' ) || 'publish' !== get_post_status( $id ) ) {
		return null;
	}
	return \WPCF7_ContactForm::get_instance( $id );
}

/**
 * Return the configured form when notification and privacy settings allow use.
 */
function active_form(): ?\WPCF7_ContactForm {
	$form = enquiry_form( (int) get_option( FORM_OPTION ) );
	if ( ! $form || ! privacy_url() ) {
		return null;
	}

	$mail       = $form->prop( 'mail' );
	$recipients = array_map( 'trim', explode( ',', (string) ( $mail['recipient'] ?? '' ) ) );
	$sender     = trim( (string) ( $mail['sender'] ?? '' ) );
	if ( ! empty( $mail['attachments'] ) || preg_match( '/[\r\n\[\]]/', $sender ) ) {
		return null;
	}
	if ( preg_match( '/^[^<>]+<([^<>]+)>$/D', $sender, $matches ) ) {
		$sender = trim( $matches[1] );
	}
	foreach ( $recipients as $recipient ) {
		if ( ! is_email( $recipient ) ) {
			return null;
		}
	}
	return is_email( $sender ) ? $form : null;
}

/**
 * Return the URL of the site's publicly accessible privacy notice.
 */
function privacy_url(): string {
	$page = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
	return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? (string) get_privacy_policy_url() : '';
}

// Make CF7 templates and private mail configuration administrative even when
// the core Editor role can otherwise read or edit forms.
add_filter(
	'map_meta_cap',
	static function ( array $caps, string $cap ): array {
		return str_starts_with( $cap, 'wpcf7_' ) && 'wpcf7_submit' !== $cap ? array( 'manage_options' ) : $caps;
	},
	20,
	2
);

// With CF7 global assets disabled, load its footer script as the form renders.
add_filter( 'wpcf7_load_js', '__return_false' );
add_filter( 'wpcf7_load_css', '__return_false' );

// A hidden decoy on the configured enquiry form. No additional third-party scripts.
add_filter(
	'wpcf7_form_elements',
	static function ( string $markup ): string {
		$form = \WPCF7_ContactForm::get_current();
		if ( $form && (int) $form->id() === (int) get_option( FORM_OPTION ) ) {
			$markup .= '<div hidden aria-hidden="true"><label>Leave empty<input name="_sme_confirm_url" autocomplete="off" tabindex="-1"></label></div>';
		}
		return $markup;
	}
);

// Use CF7's spam pipeline. Store a short-lived digest and count, without
// accepting client-supplied proxy headers or retaining raw addresses.
add_filter(
	'wpcf7_spam',
	static function ( bool $spam, \WPCF7_Submission $submission ): bool {
		$form = $submission->get_contact_form();
		if ( $spam || (int) get_option( FORM_OPTION ) !== (int) $form->id() ) {
			return $spam;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public CF7 decoy only rejects submissions.
		if ( ! active_form() || ! empty( $_POST['_sme_confirm_url'] ) ) {
			return true;
		}
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false;
		if ( ! $address ) {
			return true;
		}

		$window = 10 * MINUTE_IN_SECONDS;
		$key    = 'sme_form_' . hash_hmac( 'sha256', $address . '|' . (int) ( time() / $window ), wp_salt( 'nonce' ) );
		$count  = (int) get_transient( $key );
		if ( $count >= 5 ) {
			$submission->add_spam_log(
				array(
					'agent'  => 'sme-limit',
					'reason' => 'Rate limit',
				)
			);
			return true;
		}
		set_transient( $key, $count + 1, $window );
		return false;
	},
	20,
	2
);

// Count final outcomes only. Never retain the request or the form fields.
add_action(
	'wpcf7_submit',
	static function ( \WPCF7_ContactForm $form, array $result ): void {
		if ( (int) $form->id() !== (int) get_option( FORM_OPTION ) ) {
			return;
		}
		$status = $result['status'] ?? '';
		if ( ! in_array( $status, array( 'spam', 'mail_sent', 'mail_failed' ), true ) ) {
			return;
		}
		$submission = \WPCF7_Submission::get_instance();
		if ( 'spam' === $status && $submission && in_array( 'sme-limit', array_column( $submission->get_spam_log(), 'agent' ), true ) ) {
			$status = 'limited';
		}
		$key               = 'sme_activity_' . wp_date( 'Y-m' );
		$counts            = array_filter( (array) get_transient( $key ), 'is_int' );
		$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
		set_transient( $key, $counts, 32 * DAY_IN_SECONDS );
	},
	10,
	2
);

/**
 * Load the form handler's registered frontend assets.
 */
function enqueue_enquiry_assets(): void {
	wpcf7_enqueue_scripts();
	wpcf7_enqueue_styles();
}
