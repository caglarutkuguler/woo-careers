<?php
/**
 * Application records: storage, deletion, retention.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Applications.
 */
class Applications {

	const TYPE = 'megv_jb_app';
	const CRON = 'megv_jb_purge';
	const KEYS = array( 'job_id', 'job_title', 'status', 'name', 'email', 'phone', 'message', 'cv_file', 'cv_name', 'cv_size', 'consent_at', 'consent_text', 'notes' );

	/**
	 * Who may read applications, download CVs and change the settings.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'megv_jb_manage_capability', 'manage_options' );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'new'       => _x( 'New', 'application status', 'meg-careers' ),
			'reviewing' => _x( 'Reviewing', 'application status', 'meg-careers' ),
			'interview' => _x( 'Interview', 'application status', 'meg-careers' ),
			'offer'     => _x( 'Offer', 'application status', 'meg-careers' ),
			'hired'     => _x( 'Hired', 'application status', 'meg-careers' ),
			'rejected'  => _x( 'Rejected', 'application status', 'meg-careers' ),
		);
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_type' ) );
		add_action( 'init', array( $this, 'schedule' ), 20 );
		add_action( self::CRON, array( $this, 'purge' ) );
		add_action( 'before_delete_post', array( $this, 'delete_file' ) );
	}

	/**
	 * A private post type: no front end, no REST, no export file.
	 */
	public function register_type() {
		$cap = self::capability();

		register_post_type(
			self::TYPE,
			array(
				'label'        => __( 'Job applications', 'meg-careers' ),
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'query_var'    => false,
				'can_export'   => false,
				'supports'     => array( 'title' ),
				'map_meta_cap' => false,
				'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts' ), $cap ),
			)
		);
	}

	/**
	 * Daily clean-up.
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Delete applications older than the retention period, fifty at a time.
	 */
	public function purge() {
		if ( ! Rules::retention_readable( get_option( Settings::OPTION, array() ) ) ) {
			return;
		}
		$days = (int) Settings::get( 'retention_days' );
		$ids  = self::ids(
			array(
				'posts_per_page' => 50,
				'date_query'     => array(
					array(
						'column' => 'post_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
					),
				),
			)
		);
		$gone = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$gone;
			}
		}
		if ( 50 === $gone ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * The CV goes with its application, however the application is deleted.
	 *
	 * @param int $post_id Post.
	 */
	public function delete_file( $post_id ) {
		if ( self::TYPE === get_post_type( $post_id ) ) {
			Storage::delete( get_post_meta( $post_id, '_megv_jb_cv_file', true ) );
		}
	}

	/**
	 * IDs of applications.
	 *
	 * @param array $args Extra query arguments.
	 * @return int[]
	 */
	public static function ids( array $args ) {
		return array_map(
			'intval',
			get_posts(
				$args + array(
					'post_type'        => self::TYPE,
					'post_status'      => 'any',
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'DESC',
					'suppress_filters' => false,
				)
			)
		);
	}

	/**
	 * One record with every key present.
	 *
	 * @param int $id Application.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( $id );
		if ( ! $post || self::TYPE !== $post->post_type ) {
			return null;
		}
		$out = array(
			'id'       => (int) $post->ID,
			'received' => $post->post_date,
		);
		foreach ( self::KEYS as $key ) {
			$out[ $key ] = (string) get_post_meta( $post->ID, '_megv_jb_' . $key, true );
		}
		if ( ! in_array( $out['status'], Rules::STATUSES, true ) ) {
			$out['status'] = 'new';
		}
		return $out;
	}

	/**
	 * Store an application.
	 *
	 * @param array $data Values for KEYS.
	 * @return int 0 on failure.
	 */
	public static function create( array $data ) {
		$meta = array();
		foreach ( self::KEYS as $key ) {
			$meta[ '_megv_jb_' . $key ] = isset( $data[ $key ] ) ? $data[ $key ] : '';
		}

		// The title holds no personal data.
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::TYPE,
					'post_status' => 'private',
					'post_title'  => 'Application',
					'meta_input'  => $meta,
				)
			),
			false,
			false
		);

		return (int) $id;
	}

	/**
	 * Number of applications not yet looked at.
	 *
	 * @return int
	 */
	public static function new_count() {
		$query = new \WP_Query(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery -- Small private post type.
				'meta_query'     => array(
					array(
						'key'   => '_megv_jb_status',
						'value' => 'new',
					),
				),
			)
		);
		return (int) $query->found_posts;
	}
}
