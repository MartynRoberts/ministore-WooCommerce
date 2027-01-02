# Website Insights

Website Insights 0.2.0-dev is a standalone WordPress plugin for independent client sites. It reads an existing GA4 property and optionally Google Search Console. It does not install a Google tag or a cookie banner.

## Installation and onboarding

1. On a test installation with WordPress 6.6 or later and PHP 8.2 or later with OpenSSL, upload the Website Insights ZIP under Plugins → Add Plugin. Activate it per site. Use a separate deployment and service identity for each independent client. Multisite network activation is untested.
2. Open Website Insights → Settings. Only in the Starter local workspace with its fixture loaded you can choose Simulated data, select client roles and save. All analytics and Search Console figures will be synthetic. The live mode never substitutes a simulated report. Demo emails are blocked. Production defaults to disconnected.
3. In a client-specific Google Cloud project, enable the Google Analytics Data API and optionally the Search Console API. Create a service account without broad project roles. Add its email to GA4 Property access management as Viewer. For Search Console, add that email to the exact verified property with read access. Confirm the account can query performance reports. Do not share a service account across clients.
4. Have the hosting operator inject the service account JSON as the protected environment variable WEBSITE_INSIGHTS_SERVICE_ACCOUNT for web and cron PHP processes. Never paste it in WordPress, an issue, a repository or an email. Limit access to trusted PHP code, prevent debug dumps and HTTP logging, rotate the key, and revoke the old key. Each uncached section exchanges a signed assertion for a fresh, request-local read-only token. The fixed endpoints require HTTPS access to oauth2.googleapis.com, analyticsdata.googleapis.com and optionally www.googleapis.com. Do not enable external traffic on the local fixtures.
5. Choose Google APIs, enter the numeric property ID (different from a G- measurement ID) and matching property time zone such as Europe/London. Optionally enter the exact Search Console identifier, including the trailing slash for URL prefixes or sc-domain:example.org for a domain. Use Save and test. After a permission error, retest as an administrator.
6. Map event names, choose branding, select trusted roles and save. Administrators manage settings. The dedicated view_website_insights capability permits viewing and CSV export. Treat readers as authorised recipients of all reports, including search queries. Do not grant to public subscriber roles. The wi_defaults filter accepts installation defaults before saved settings take precedence. SME Core is optional and can display the summary via sme_overview_insights.
7. Preview Reports before enabling mail. Enter authorised addresses separated by commas. Each receives a separate HTML message. Schedule previous-month delivery on the first day or the previous seven days on Monday, in property time. Configure reliable WP-Cron execution. The first eligible hourly run attempts delivery once per period. Check the status in Settings and verify arrival separately. Manually resend only after checking recipients and failures. Finalised Search Console results can still be incomplete.
8. Disconnect in Settings to stop reads, tracking and scheduled delivery. Revoke the Google grant and remove the hosting secret at offboarding. Deactivation clears the scheduled hook and keeps settings. Remove wi_config and wi_delivery separately when permanently retiring the site. Cached reports use expiring site transients, with a default 12-hour refresh and a further 24-hour fallback window. Include expired transient cleanup, exports, reports, logs and backups in the retention plan.

## Client guide

Start with Overview for the last 30 completed days. Compare the same number of preceding days, or the preceding calendar month for Last month. Today and This month can include partial data. Custom periods support up to 366 days. The graph selector switches metrics. Move the slider with arrow keys or expand Daily figures. Select column headings to sort the returned rows. Tables can include up to 400 top rows.

Use Traffic to find sources and devices, Content for entry pages and views, Conversions for accepted events and click intent, and Search Performance for Google search clicks, queries, impressions and positions. Search Console uses Pacific dates and final data can lag. GA4 total users are measured visitors. Enquiry rate means accepted events per 100 sessions, not the percentage of unique people who became customers. A submission does not confirm delivery or a qualified lead. Consent, blockers, configured filters, thresholds and unknown automation affect measurement. GA4 excludes known bots without exposing a rejected count. An external traffic classifier is needed to report bot request volumes.

For the Traffic quality panel a host adapter can filter wi_request_counts with four arguments (empty array, ISO start, ISO end, property time zone). Return mutually exclusive nonnegative integer request counts under human, crawler, bot and unknown, or an empty array when unavailable. Supply cached aggregates only. No firewall integration is bundled.

## Privacy and conversion setup

Start with reporting only. Review purposes, lawful bases, processor agreements, international transfers, access, retention and privacy notices with the controller. Do not send personal information to Google. Exclude personal URL paths, query parameters, search strings, form values, link destinations and page titles at source. Check the existing tag, enhanced measurement, automatic form interactions and tag manager rules for leakage or duplicates. Masking in the dashboard cannot undo collection. Keep the site disconnected if the underlying data is unsafe. Installation does not establish UK GDPR or PECR compliance.

The optional browser bridge is off by default and skipped for signed-in visitors. Use an existing Google tag for the intended single destination. Configure the site's consent platform to block analytics until permitted and update Google Consent Mode on grant and withdrawal. Define window.wiAnalyticsAllowed as a synchronous function that returns the boolean true only when the current analytics choice permits it. The plugin checks this on each event and never changes Google consent state, queues refused events or reads form contents. Never hardcode permission. Without a bridge or gtag the plugin sends nothing. Test acceptance, refusal and withdrawal in the actual browser network panel.

Use one integration per form. Contact Form 7 uses wpcf7mailsent. Optional jQuery adapters listen for wpformsAjaxSubmitSuccess, gform_confirmation_loaded, fluentform_submission_success and Elementor .elementor-form submit_success. Confirm the installed forms emit those success events. Non-AJAX redirects and unsupported configurations require an existing success-only GA4 implementation. A 1.5-second duplicate guard suppresses rapid repeats by target. Custom, booking and quote completions are read from GA4. Leave tracking off for events already owned by another tag. Audit multiple destinations and avoid counting clicks as sales.

## Testing and dependencies

From the starter run node scripts/package.mjs to create the ZIP. See docs/website-insights.md for fixture tests and outstanding release checks. On staging, compare each section with a synthetic Google test property, test rotation and denied access, confirm the correct date boundaries and at-most-once events, review consent and network requests, test mail capture and run accessibility, security and plugin lifecycle checks before release.

GPL-2.0-or-later. No bundled third-party runtime libraries or paid dependencies. Uses WordPress core APIs (GPL-2.0-or-later), PHP JSON and OpenSSL extensions supplied by the host, native SVG and optional WordPress-provided jQuery (MIT). Google services have their own terms. Development tests use the repository's pinned Playwright and axe tooling.

[Google service accounts](https://developers.google.com/identity/protocols/oauth2/service-account) · [GA4 reporting](https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/batchRunReports) · [Search Console](https://developers.google.com/webmaster-tools/v1/searchanalytics/query) · [Consent Mode](https://developers.google.com/tag-platform/security/guides/consent) · [ICO guidance](https://ico.org.uk/for-organisations/direct-marketing-and-privacy-and-electronic-communications/guidance-on-the-use-of-storage-and-access-technologies/)

## Visitor actions and reports

Keep collection off on demos. The ZIP omits the synthetic report generator. Saved simulated mode reads as disconnected without it. On a separately approved installation, review every event mapping before enabling the existing consent bridge and tag. Existing saved configurations leave the new mappings blank. Set the desired names in Settings, leaving unwanted fields blank. Keep a single owner per event.

| Default name | What counts |
| --- | --- |
| menu_view | A page containing at least one populated menu at DOM ready |
| event_view | A populated individual event page at DOM ready |
| booking_click | An external reservation or booking enquiry link |
| phone_click | Any telephone link, including reservation calls |
| directions_click | A directions link or opening travel details |
| ticket_click | A ticket link |
| menu_download | A download link inside a block with the additional CSS class `sme-menu-download` |
| enquiry_success | A selected adapter's accepted submission |

Views count once per document when consent is already granted. Consent changes apply to subsequent actions. No backfill. Clicks measure intent only. Completed booking is a separate report-only mapping. Keep the request destination, form contents and page path out of events. Use the local browser suite with a memory-only tag stub. Verify the consent bridge and the real tag's automatic collection separately before any approved use.
