<?php
/**
 * Personal data export and erasure, fifty records per page.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy tools.
 */
class Privacy {

	const PER_PAGE = 50;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( 'admin_init', array( $this, 'policy_text' ) );
		add_action( 'wp_privacy_personal_data_export_file_created', array( $this, 'add_files' ), 10, 4 );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporters( $exporters ) {
		$exporters['meg-careers'] = array(
			'exporter_friendly_name' => __( 'Job applications', 'meg-careers' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function erasers( $erasers ) {
		$erasers['meg-careers'] = array(
			'eraser_friendly_name' => __( 'Job applications', 'meg-careers' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Applications sent with an address.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return int[]
	 */
	private function find( $email, $page ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email ) {
			return array();
		}
		return Applications::ids(
			array(
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, (int) $page ),
				// phpcs:ignore WordPress.DB.SlowDBQuery -- Privacy request.
				'meta_query'     => array(
					array(
						'key'   => '_megv_jb_email',
						'value' => $email,
					),
				),
			)
		);
	}

	/**
	 * Export.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$ids    = $this->find( $email, $page );
		$data   = array();
		$labels = array(
			'job_title'    => __( 'Position', 'meg-careers' ),
			'status'       => __( 'Status', 'meg-careers' ),
			'name'         => __( 'Name', 'meg-careers' ),
			'email'        => __( 'E-mail', 'meg-careers' ),
			'phone'        => __( 'Phone', 'meg-careers' ),
			'message'      => __( 'Cover letter', 'meg-careers' ),
			'cv_name'      => __( 'CV file name', 'meg-careers' ),
			'consent_at'   => __( 'Consent given (UTC)', 'meg-careers' ),
			'consent_text' => __( 'Consent text', 'meg-careers' ),
			'notes'        => __( 'Internal notes', 'meg-careers' ),
		);

		foreach ( $ids as $id ) {
			$app  = Applications::get( $id );
			$rows = array(
				array(
					'name'  => __( 'Received', 'meg-careers' ),
					'value' => $app['received'],
				),
			);
			foreach ( $labels as $key => $label ) {
				if ( '' !== $app[ $key ] ) {
					$rows[] = array(
						'name'  => $label,
						'value' => $app[ $key ],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'megv-jb',
				'group_label' => __( 'Job applications', 'meg-careers' ),
				'item_id'     => 'megv-jb-' . $id,
				'data'        => $rows,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Put the CV files into the export archive, beside the report.
	 *
	 * @param string $archive    Path of the archive.
	 * @param string $url        Address of the archive.
	 * @param string $report     Path of the HTML report.
	 * @param int    $request_id Request.
	 */
	public function add_files( $archive, $url, $report, $request_id ) {
		$request = wp_get_user_request( $request_id );
		if ( ! $request || ! class_exists( '\ZipArchive' ) ) {
			return;
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $archive ) ) {
			return;
		}
		$page = 1;
		do {
			$ids  = $this->find( $request->email, $page++ );
			$more = count( $ids ) === self::PER_PAGE;
			foreach ( $ids as $id ) {
				$app   = Applications::get( $id );
				$bytes = $app && $app['cv_file'] ? Storage::read( $app['cv_file'] ) : false;
				if ( false !== $bytes ) {
					$zip->addFromString( 'job-application-files/' . $id . '-' . sanitize_file_name( $app['cv_name'] ), $bytes );
				}
			}
		} while ( $more );
		$zip->close();
	}

	/**
	 * Erase. Always reads the first page because records disappear as they are deleted.
	 *
	 * @param string $email Address.
	 * @return array
	 */
	public function erase( $email ) {
		$ids     = $this->find( $email, 1 );
		$removed = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$removed;
			}
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $removed < count( $ids ),
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE || 0 === $removed,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$days = (int) Settings::get( 'retention_days' );
		$text = sprintf(
			/* translators: %d: days. */
			_n(
				'When you apply for a job we store your name, e-mail address, phone number, cover letter and CV, and the time you gave your consent. We use them only to assess your application and delete them after %d day. A cookie is set when you send the form, to limit repeated submissions; it lasts one day. For the same purpose we keep counters and a scrambled fingerprint of what was sent, for up to one day.',
				'When you apply for a job we store your name, e-mail address, phone number, cover letter and CV, and the time you gave your consent. We use them only to assess your application and delete them after %d days. A cookie is set when you send the form, to limit repeated submissions; it lasts one day. For the same purpose we keep counters and a scrambled fingerprint of what was sent, for up to one day.',
				$days,
				'meg-careers'
			),
			$days
		);
		wp_add_privacy_policy_content( 'MEG Careers', wp_kses_post( wpautop( $text ) ) );
	}
}
