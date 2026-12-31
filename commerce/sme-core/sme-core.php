<?php
/**
 * Plugin Name: SME Core
 * Description: Shared business information and enquiry integration for SME sites.
 * Version: 0.2.0-dev
 * Requires at least: 7.1
 * Requires PHP: 8.3
 * Text Domain: sme-core
 * License: GPL-2.0-or-later
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/business.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/reservation-admin.php';
require_once __DIR__ . '/includes/enquiry.php';
require_once __DIR__ . '/includes/block.php';
require_once __DIR__ . '/includes/brief.php';
require_once __DIR__ . '/includes/modules.php';
require_once __DIR__ . '/includes/features.php';
require_once __DIR__ . '/includes/dashboard.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\schedule_module_routes' );
