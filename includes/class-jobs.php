<?php
/**
 * The job post type, its department and location lists and the details box.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Jobs.
 */
class Jobs {

	const TYPE       = 'megv_jb_job';
	const DEPARTMENT = 'megv_jb_dept';
	const LOCATION   = 'megv_jb_loc';

	/**
	 * Employment type labels.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'FULL_TIME'  => __( 'Full-time', 'meg-careers' ),
			'PART_TIME'  => __( 'Part-time', 'meg-careers' ),
			'CONTRACTOR' => __( 'Contract', 'meg-careers' ),
			'TEMPORARY'  => __( 'Temporary', 'meg-careers' ),
			'INTERN'     => __( 'Internship', 'meg-careers' ),
			'OTHER'      => __( 'Other', 'meg-careers' ),
		);
	}

	/**
	 * Work mode labels.
	 *
	 * @return array
	 */
	public static function modes() {
		return array(
			'onsite' => __( 'On-site', 'meg-careers' ),
			'hybrid' => __( 'Hybrid', 'meg-careers' ),
			'remote' => __( 'Remote', 'meg-careers' ),
		);
	}

	/**
	 * Details of a job with every key present.
	 *
	 * @param int $job_id Job.
	 * @return array
	 */
	public static function details( $job_id ) {
		$out = array();
		foreach ( array( 'type', 'mode', 'country', 'deadline', 'closed' ) as $key ) {
			$out[ $key ] = (string) get_post_meta( $job_id, '_megv_jb_' . $key, true );
		}
		foreach ( array(
			'department' => self::DEPARTMENT,
			'location'   => self::LOCATION,
		) as $key => $taxonomy ) {
			$terms       = get_the_terms( $job_id, $taxonomy );
			$out[ $key ] = is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
		}
		$out['open'] = Rules::is_open( '1' === $out['closed'], $out['deadline'], current_time( 'Y-m-d' ) );

		return $out;
	}

	/**
	 * Whether a job takes applications now.
	 *
	 * @param int $job_id Job.
	 * @return bool
	 */
	public static function accepts( $job_id ) {
		$post = get_post( $job_id );

		return $post && self::TYPE === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password && self::details( $job_id )['open'];
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_types' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( $this, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'box_assets' ) );
		add_action( 'save_post_' . self::TYPE, array( $this, 'save' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
	}

	/**
	 * Post type and taxonomies.
	 */
	public function register_types() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Jobs', 'meg-careers' ),
					'singular_name'      => __( 'Job', 'meg-careers' ),
					'add_new'            => __( 'Add job', 'meg-careers' ),
					'add_new_item'       => __( 'Add job', 'meg-careers' ),
					'edit_item'          => __( 'Edit job', 'meg-careers' ),
					'new_item'           => __( 'New job', 'meg-careers' ),
					'view_item'          => __( 'View job', 'meg-careers' ),
					'search_items'       => __( 'Search jobs', 'meg-careers' ),
					'not_found'          => __( 'No jobs found.', 'meg-careers' ),
					'not_found_in_trash' => __( 'No jobs found in Trash.', 'meg-careers' ),
					'all_items'          => __( 'All jobs', 'meg-careers' ),
				),
				'public'          => true,
				'has_archive'     => false,
				'show_in_rest'    => true,
				'menu_icon'       => 'dashicons-businessperson',
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'supports'        => array( 'title', 'editor', 'excerpt', 'revisions', 'page-attributes' ),
				'rewrite'         => array(
					'slug'       => sanitize_title( apply_filters( 'megv_jb_job_slug', 'jobs' ) ),
					'with_front' => false,
				),
			)
		);

		foreach ( array(
			self::DEPARTMENT => array( __( 'Departments', 'meg-careers' ), __( 'Department', 'meg-careers' ), __( 'Add department', 'meg-careers' ) ),
			self::LOCATION   => array( __( 'Job locations', 'meg-careers' ), __( 'Location (city or area)', 'meg-careers' ), __( 'Add location', 'meg-careers' ) ),
		) as $taxonomy => $labels ) {
			register_taxonomy(
				$taxonomy,
				self::TYPE,
				array(
					'labels'             => array(
						'name'          => $labels[0],
						'singular_name' => $labels[1],
						'add_new_item'  => $labels[2],
					),
					'hierarchical'       => true,
					'public'             => false,
					'publicly_queryable' => false,
					'show_ui'            => true,
					'show_in_rest'       => true,
					'show_admin_column'  => true,
					'rewrite'            => false,
					'capabilities'       => array(
						'manage_terms' => 'edit_pages',
						'edit_terms'   => 'edit_pages',
						'delete_terms' => 'edit_pages',
						'assign_terms' => 'edit_pages',
					),
				)
			);
		}
	}

	/**
	 * Details box.
	 */
	public function add_box() {
		add_meta_box( 'megv_jb_details', __( 'Job details', 'meg-careers' ), array( $this, 'box' ), self::TYPE, 'side', 'high' );
	}

	/**
	 * Keeps the fields of the box inside it, on the job edit screen only.
	 */
	public function box_assets() {
		$screen = get_current_screen();

		if ( $screen && 'post' === $screen->base && self::TYPE === $screen->post_type ) {
			wp_enqueue_style( 'megv-jb-editor', plugins_url( 'assets/job-editor.css', MEGV_JB_FILE ), array(), asset_version( 'assets/job-editor.css' ) );
		}
	}

	/**
	 * Render the box.
	 *
	 * @param \WP_Post $post Job.
	 */
	public function box( $post ) {
		$d = self::details( $post->ID );
		wp_nonce_field( 'megv_jb_job', 'megv_jb_nonce' );

		foreach ( array(
			'type' => array( __( 'Employment type', 'meg-careers' ), self::types() ),
			'mode' => array( __( 'Work arrangement', 'meg-careers' ), self::modes() ),
		) as $key => $field ) {
			printf( '<p><label for="megv-jb-%1$s">%2$s</label><br><select class="widefat" id="megv-jb-%1$s" name="megv_jb_%1$s"><option value="">%3$s</option>', esc_attr( $key ), esc_html( $field[0] ), esc_html__( 'Not stated', 'meg-careers' ) );
			foreach ( $field[1] as $value => $label ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $d[ $key ], $value, false ), esc_html( $label ) );
			}
			echo '</select></p>';
		}
		?>
		<p>
			<label for="megv-jb-country"><?php esc_html_e( 'Country code', 'meg-careers' ); ?></label><br>
			<input class="widefat" id="megv-jb-country" name="megv_jb_country" type="text" maxlength="2" pattern="[A-Za-z]{2}" value="<?php echo esc_attr( $d['country'] ); ?>" placeholder="GB">
			<span class="description"><?php esc_html_e( 'Two letters. Remote jobs need it to appear in job search results.', 'meg-careers' ); ?></span>
		</p>
		<p>
			<label for="megv-jb-deadline"><?php esc_html_e( 'Last day to apply', 'meg-careers' ); ?></label><br>
			<input class="widefat" id="megv-jb-deadline" name="megv_jb_deadline" type="date" value="<?php echo esc_attr( $d['deadline'] ); ?>">
			<span class="description"><?php esc_html_e( 'The job closes by itself after this day. Empty means no end date.', 'meg-careers' ); ?></span>
		</p>
		<p><label><input type="checkbox" name="megv_jb_closed" value="1" <?php checked( $d['closed'], '1' ); ?>> <?php esc_html_e( 'Closed: stop taking applications', 'meg-careers' ); ?></label></p>
		<?php
	}

	/**
	 * Save the box.
	 *
	 * @param int $post_id Job.
	 */
	public function save( $post_id ) {
		if ( ! isset( $_POST['megv_jb_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['megv_jb_nonce'] ), 'megv_jb_job' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$get = static function ( $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
			return isset( $_POST[ 'megv_jb_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'megv_jb_' . $key ] ) ) : '';
		};

		$type     = $get( 'type' );
		$mode     = $get( 'mode' );
		$country  = strtoupper( $get( 'country' ) );
		$deadline = $get( 'deadline' );

		update_post_meta( $post_id, '_megv_jb_type', in_array( $type, Rules::EMPLOYMENT_TYPES, true ) ? $type : '' );
		update_post_meta( $post_id, '_megv_jb_mode', in_array( $mode, Rules::WORK_MODES, true ) ? $mode : '' );
		update_post_meta( $post_id, '_megv_jb_country', preg_match( '/^[A-Z]{2}$/D', $country ) ? $country : '' );
		update_post_meta( $post_id, '_megv_jb_deadline', Rules::valid_date( $deadline ) ? $deadline : '' );
		update_post_meta( $post_id, '_megv_jb_closed', '1' === $get( 'closed' ) ? '1' : '' );
	}

	/**
	 * List columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : '';
		unset( $columns['date'] );
		$columns['megv_jb_state'] = __( 'Applications', 'meg-careers' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Job.
	 */
	public function column( $column, $post_id ) {
		if ( 'megv_jb_state' !== $column ) {
			return;
		}
		$d = self::details( $post_id );
		echo esc_html( $d['open'] ? __( 'Open', 'meg-careers' ) : __( 'Closed', 'meg-careers' ) );
		if ( $d['deadline'] ) {
			echo '<br>' . esc_html( mysql2date( get_option( 'date_format' ), $d['deadline'] . ' 00:00:00' ) );
		}
	}
}
