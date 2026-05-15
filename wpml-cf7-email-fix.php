<?php
/**
 * Plugin Name: WPML CF7 Email Fix
 * Plugin URI:  https://github.com/robwent/wpml-cf7-email-fix
 * Description: Prevents WPML from auto-translating Contact Form 7 mail template fields, which corrupts mail-tags like [your-name] and [your-email].
 * Version:     1.0.0
 * Author:      Rob Went
 * Author URI:  https://robertwent.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Requires at least: 5.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switch CF7's _mail and _mail_2 postmeta from "translate" to "copy-once" in
 * WPML's parsed config.
 *
 * Contact Form 7 stores its email templates in two serialized postmeta keys:
 * _mail and _mail_2. Each contains subject, body, recipient, sender, etc.,
 * any of which may include CF7 mail-tags like [your-name] or [tours].
 *
 * WPML Multilingual for CF7 ships a wpml-config.xml that declares these
 * fields as action="translate" and exposes the "subject" and "body" sub-keys
 * as translatable text. When "Translate Everything" / automatic translation
 * runs, the mail-tags inside subject and body get translated into the target
 * language (e.g. [your-first-name] becomes [votre-prenom] in French). CF7
 * then prints those translated tags literally in the notification email
 * instead of substituting in the submitted form value.
 *
 * Switching the action to "copy-once" means that on first translation of a
 * form the source _mail / _mail_2 is duplicated verbatim (tags intact), and
 * thereafter WPML leaves the translated form's mail config alone — so the
 * subject/body can be hand-edited in CF7's per-language form admin and stick.
 */
add_filter( 'wpml_config_array', 'wpml_cf7_email_fix_set_copy_once' );
function wpml_cf7_email_fix_set_copy_once( $config ) {
	if ( empty( $config['wpml-config']['custom-fields']['custom-field'] ) ) {
		return $config;
	}

	$targets = [ '_mail', '_mail_2' ];

	foreach ( $config['wpml-config']['custom-fields']['custom-field'] as &$field ) {
		if ( is_array( $field )
			&& isset( $field['value'], $field['attr']['action'] )
			&& in_array( $field['value'], $targets, true ) ) {
			$field['attr']['action'] = 'copy-once';
		}
	}
	unset( $field );

	return $config;
}

/**
 * Runtime safety net: flag CF7 mail subject/body fields as non-translatable
 * in the translation job package, in case WPML's cached settings still hold
 * the old "translate" action before its config has been re-parsed.
 *
 * $package['contents'] is keyed by field_type (e.g. field-_mail-0-subject,
 * field-_mail_2-0-body). Setting translate=0 keeps the original value in the
 * translated post and prevents ATE / Translate Everything from sending the
 * string through machine translation.
 */
add_filter( 'wpml_tm_translation_job_data', 'wpml_cf7_email_fix_skip_mail_fields', PHP_INT_MAX, 2 );
function wpml_cf7_email_fix_skip_mail_fields( $package, $post ) {
	$post_type = is_object( $post ) && isset( $post->post_type ) ? $post->post_type : null;
	if ( 'wpcf7_contact_form' !== $post_type ) {
		return $package;
	}

	if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
		return $package;
	}

	foreach ( $package['contents'] as $field_type => &$entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		if ( preg_match( '/^field-_mail(_2)?-\d+-(subject|body)$/', $field_type ) ) {
			$entry['translate'] = 0;
		}
	}
	unset( $entry );

	return $package;
}
