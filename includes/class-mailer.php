<?php
/**
 * The two e-mails. They use the WooCommerce e-mail frame when WooCommerce is there.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Mail.
 */
class Mailer {

	/**
	 * Send one message.
	 *
	 * @param string|string[] $to      Recipients.
	 * @param string          $subject Subject.
	 * @param string          $heading Heading.
	 * @param string[]        $lines   Paragraphs, plain text.
	 * @param string          $kind    admin or applicant.
	 * @param string          $reply   Reply-To address.
	 * @return bool
	 */
	private static function send( $to, $subject, $heading, array $lines, $kind, $reply = '' ) {
		/**
		 * Return false to stop e-mails, for example on a public demo.
		 */
		if ( ! apply_filters( 'megv_jb_send_mail', true, $kind ) ) {
			return false;
		}
		$headers = array();
		if ( '' !== $reply ) {
			$headers[] = 'Reply-To: ' . $reply;
		}

		if ( function_exists( 'WC' ) && WC() ) {
			$body = '';
			foreach ( $lines as $line ) {
				$body .= '<p>' . make_clickable( esc_html( $line ) ) . '</p>';
			}
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
			$mailer    = WC()->mailer();

			return (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $body ), $headers );
		}

		return wp_mail( $to, $subject, implode( "\n\n", $lines ), $headers );
	}

	/**
	 * Tell the site about a new application. No CV and no cover letter leave the site.
	 *
	 * @param array $app Application.
	 * @return bool
	 */
	public static function notify_admin( array $app ) {
		if ( ! Settings::get( 'notify_admin' ) ) {
			return false;
		}
		$to = Rules::recipients( Settings::get( 'recipients' ) );
		if ( ! $to ) {
			$to = array( get_option( 'admin_email' ) );
		}
		$position = '' !== $app['job_title'] ? $app['job_title'] : __( 'Open application', 'meg-careers' );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		return self::send(
			$to,
			/* translators: 1: site title, 2: job title. */
			sprintf( __( '[%1$s] New application for %2$s', 'meg-careers' ), $site, $position ),
			__( 'New job application', 'meg-careers' ),
			array(
				/* translators: %s: job title. */
				sprintf( __( 'Position: %s', 'meg-careers' ), $position ),
				/* translators: %s: applicant name. */
				sprintf( __( 'Name: %s', 'meg-careers' ), $app['name'] ),
				/* translators: %s: e-mail address. */
				sprintf( __( 'E-mail: %s', 'meg-careers' ), $app['email'] ),
				__( 'Open the application in the dashboard to read it and download the CV:', 'meg-careers' ),
				admin_url( 'edit.php?post_type=' . Jobs::TYPE . '&page=megv-jb-applications&application=' . (int) $app['id'] ),
			),
			'admin',
			$app['email']
		);
	}

	/**
	 * Confirm receipt. Nothing the visitor typed is repeated, so the form cannot be used to
	 * send someone else a message of the sender's choosing.
	 *
	 * @param array $app Application.
	 * @return bool
	 */
	public static function confirm_applicant( array $app ) {
		if ( ! Settings::get( 'confirm_applicant' ) ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$days = (int) Settings::get( 'retention_days' );

		return self::send(
			$app['email'],
			/* translators: %s: site title. */
			sprintf( __( 'Your application to %s', 'meg-careers' ), $site ),
			__( 'We have received your application', 'meg-careers' ),
			array(
				'' !== $app['job_title']
					/* translators: 1: job title, 2: site title. */
					? sprintf( __( 'Thank you for applying for %1$s at %2$s.', 'meg-careers' ), $app['job_title'], $site )
					/* translators: %s: site title. */
					: sprintf( __( 'Thank you for your application to %s.', 'meg-careers' ), $site ),
				/* translators: %d: days. */
				sprintf( _n( 'Your details are deleted after %d day.', 'Your details are deleted after %d days.', $days, 'meg-careers' ), $days ),
				__( 'To have them deleted sooner, or if you did not send an application, reply to this e-mail.', 'meg-careers' ),
			),
			'applicant',
			current( array_merge( Rules::recipients( Settings::get( 'recipients' ) ), array( get_option( 'admin_email' ) ) ) )
		);
	}
}
