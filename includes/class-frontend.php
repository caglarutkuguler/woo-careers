<?php
/**
 * Job list (block and shortcode), job page, search engine data.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class Frontend {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'assets_and_block' ) );
		add_shortcode( 'megv_careers', array( $this, 'list_shortcode' ) );
		add_shortcode( 'megv_careers_apply', array( $this, 'apply_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		// After wpautop, so the form is left alone.
		add_filter( 'the_content', array( $this, 'job_page' ), 20 );
		add_action( 'wp_head', array( $this, 'json_ld' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
	}

	/**
	 * Register styles, scripts and the block.
	 */
	public function assets_and_block() {
		wp_register_style( 'megv-jb', plugins_url( 'assets/careers.css', MEGV_JB_FILE ), array(), asset_version( 'assets/careers.css' ) );
		wp_register_script(
			'megv-jb',
			plugins_url( 'assets/careers.js', MEGV_JB_FILE ),
			array(),
			asset_version( 'assets/careers.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'megv-jb-block',
			plugins_url( 'blocks/jobs/editor.js', MEGV_JB_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			asset_version( 'blocks/jobs/editor.js' ),
			true
		);
		wp_set_script_translations( 'megv-jb-block', 'meg-careers', MEGV_JB_PATH . 'languages' );

		register_block_type( MEGV_JB_PATH . 'blocks/jobs', array( 'render_callback' => array( $this, 'list_block' ) ) );
	}

	/**
	 * Load the style in the head on pages that will need it.
	 */
	public function enqueue() {
		$post = get_post();
		if ( is_singular( Jobs::TYPE ) || ( is_singular() && $post && ( has_shortcode( $post->post_content, 'megv_careers' ) || has_shortcode( $post->post_content, 'megv_careers_apply' ) ) ) ) {
			wp_enqueue_style( 'megv-jb' );
		}
	}

	/**
	 * Shortcode [megv_careers department="" per_page="10" filters="yes"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function list_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'department' => '',
				'per_page'   => 10,
				'filters'    => 'yes',
			),
			$atts,
			'megv_careers'
		);
		return $this->job_list( $atts['department'], (int) $atts['per_page'], 'no' !== $atts['filters'] );
	}

	/**
	 * Block.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public function list_block( $attributes ) {
		return $this->job_list(
			isset( $attributes['department'] ) ? $attributes['department'] : '',
			isset( $attributes['perPage'] ) ? (int) $attributes['perPage'] : 10,
			! isset( $attributes['showFilters'] ) || $attributes['showFilters']
		);
	}

	/**
	 * Shortcode [megv_careers_apply].
	 *
	 * @return string
	 */
	public function apply_shortcode() {
		if ( ! Settings::get( 'open_applications' ) ) {
			return current_user_can( Applications::capability() )
				? '<p>' . esc_html__( 'Open applications are switched off in Jobs → Settings. Only administrators see this note.', 'meg-careers' ) . '</p>'
				: '';
		}
		return Form::render( 0 );
	}

	/**
	 * A value from the filter form.
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private function filter_value( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_title( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Open jobs, filtered and paged.
	 *
	 * @param string $department Department slug fixed by the page owner.
	 * @param int    $per_page   Per page.
	 * @param bool   $filters    Show the filter form.
	 * @return string
	 */
	private function job_list( $department, $per_page, $filters ) {
		wp_enqueue_style( 'megv-jb' );

		$department = sanitize_title( $department );
		$chosen     = array(
			'megv_dept' => $department ? '' : $this->filter_value( 'megv_dept' ),
			'megv_loc'  => $this->filter_value( 'megv_loc' ),
			'megv_type' => strtoupper( $this->filter_value( 'megv_type' ) ),
			'megv_mode' => $this->filter_value( 'megv_mode' ),
		);
		$page       = max( 1, (int) Rules::whole( $this->filter_value( 'megv_page' ), 1, 10000 ) );

		$meta = array(
			'relation' => 'AND',
			array(
				'relation' => 'OR',
				array(
					'key'     => '_megv_jb_closed',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_megv_jb_closed',
					'value'   => '1',
					'compare' => '!=',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_megv_jb_deadline',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => '_megv_jb_deadline',
					'value' => '',
				),
				array(
					'key'     => '_megv_jb_deadline',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
				),
			),
		);
		if ( in_array( $chosen['megv_type'], Rules::EMPLOYMENT_TYPES, true ) ) {
			$meta[] = array(
				'key'   => '_megv_jb_type',
				'value' => $chosen['megv_type'],
			);
		}
		if ( in_array( $chosen['megv_mode'], Rules::WORK_MODES, true ) ) {
			$meta[] = array(
				'key'   => '_megv_jb_mode',
				'value' => $chosen['megv_mode'],
			);
		}

		$tax = array();
		foreach ( array(
			Jobs::DEPARTMENT => $department ? $department : $chosen['megv_dept'],
			Jobs::LOCATION   => $chosen['megv_loc'],
		) as $taxonomy => $slug ) {
			if ( $slug ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $slug,
				);
			}
		}

		$query = new \WP_Query(
			array(
				'post_type'      => Jobs::TYPE,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => max( 1, min( 50, $per_page ) ),
				'paged'          => $page,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery -- Job lists are small.
				'meta_query'     => $meta,
				// phpcs:ignore WordPress.DB.SlowDBQuery
				'tax_query'      => $tax,
			)
		);

		$html = '<div class="megv-jb-list" id="megv-jb-list">';
		if ( $filters ) {
			$html .= $this->filter_form( $chosen, (bool) $department );
		}

		if ( ! $query->posts ) {
			$html .= '<p class="megv-jb-empty">' . esc_html( array_filter( $chosen ) ? __( 'No open positions match these filters.', 'meg-careers' ) : __( 'There are no open positions at the moment.', 'meg-careers' ) ) . '</p>';
		} else {
			$html .= '<ul class="megv-jb-jobs">';
			foreach ( $query->posts as $job ) {
				$excerpt = $job->post_excerpt ? $job->post_excerpt : wp_trim_words( excerpt_remove_blocks( strip_shortcodes( $job->post_content ) ), 30 );
				if ( ! $excerpt ) {
					$excerpt = wp_trim_words( strip_shortcodes( $job->post_content ), 30 );
				}
				$html .= '<li class="megv-jb-job"><h3 class="megv-jb-title"><a href="' . esc_url( get_permalink( $job ) ) . '">' . esc_html( get_the_title( $job ) ) . '</a></h3>';
				$html .= $this->facts( $job->ID );
				if ( $excerpt ) {
					$html .= '<p class="megv-jb-excerpt">' . esc_html( wp_strip_all_tags( $excerpt ) ) . '</p>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
		}

		if ( $query->max_num_pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => esc_url_raw( add_query_arg( 'megv_page', '%#%' ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $query->max_num_pages,
					'prev_text' => __( 'Previous', 'meg-careers' ),
					'next_text' => __( 'Next', 'meg-careers' ),
				)
			);
			$html .= '<nav class="megv-jb-pages" aria-label="' . esc_attr__( 'Job pages', 'meg-careers' ) . '">' . wp_kses_post( $links ) . '</nav>';
		}

		return $html . '</div>';
	}

	/**
	 * The filter form. Only choices that exist are offered.
	 *
	 * @param array $chosen Current values.
	 * @param bool  $fixed  Department is fixed.
	 * @return string
	 */
	private function filter_form( array $chosen, $fixed ) {
		$selects = array();
		foreach ( array(
			'megv_dept' => array( Jobs::DEPARTMENT, __( 'Department', 'meg-careers' ) ),
			'megv_loc'  => array( Jobs::LOCATION, __( 'Location', 'meg-careers' ) ),
		) as $name => $info ) {
			if ( $fixed && 'megv_dept' === $name ) {
				continue;
			}
			$terms = get_terms( array( 'taxonomy' => $info[0] ) );
			if ( is_array( $terms ) && $terms ) {
				$selects[ $name ] = array( $info[1], wp_list_pluck( $terms, 'name', 'slug' ) );
			}
		}
		$selects['megv_type'] = array( __( 'Employment type', 'meg-careers' ), Jobs::types() );
		$selects['megv_mode'] = array( __( 'Work arrangement', 'meg-careers' ), Jobs::modes() );

		$action = remove_query_arg( array( 'megv_dept', 'megv_loc', 'megv_type', 'megv_mode', 'megv_page' ) );
		$html   = '<form class="megv-jb-filters" method="get" action="' . esc_url( $action ) . '#megv-jb-list">';

		// A GET form drops the query string of its action (plain permalinks).
		$query = (string) wp_parse_url( $action, PHP_URL_QUERY );
		if ( $query ) {
			wp_parse_str( $query, $keep );
			foreach ( $keep as $key => $value ) {
				if ( is_string( $value ) ) {
					$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
				}
			}
		}

		foreach ( $selects as $name => $select ) {
			$html .= '<label class="megv-jb-filter"><span>' . esc_html( $select[0] ) . '</span><select name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'All', 'meg-careers' ) . '</option>';
			foreach ( $select[1] as $value => $label ) {
				$html .= '<option value="' . esc_attr( $value ) . '" ' . selected( (string) $chosen[ $name ], (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$html .= '</select></label>';
		}

		return $html . '<button type="submit" class="button wp-element-button">' . esc_html__( 'Show jobs', 'meg-careers' ) . '</button></form>';
	}

	/**
	 * Short facts about a job.
	 *
	 * @param int $job_id Job.
	 * @return string
	 */
	private function facts( $job_id ) {
		$d     = Jobs::details( $job_id );
		$types = Jobs::types();
		$modes = Jobs::modes();
		$facts = array_filter(
			array(
				$d['department'],
				$d['location'],
				isset( $types[ $d['type'] ] ) ? $types[ $d['type'] ] : '',
				isset( $modes[ $d['mode'] ] ) ? $modes[ $d['mode'] ] : '',
			)
		);
		if ( $d['open'] && $d['deadline'] ) {
			/* translators: %s: date. */
			$facts[] = sprintf( __( 'Apply by %s', 'meg-careers' ), mysql2date( get_option( 'date_format' ), $d['deadline'] . ' 00:00:00' ) );
		}
		if ( ! $facts ) {
			return '';
		}
		$html = '<ul class="megv-jb-facts">';
		foreach ( $facts as $fact ) {
			$html .= '<li>' . esc_html( $fact ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Facts before the description, form after it.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public function job_page( $content ) {
		if ( ! is_singular( Jobs::TYPE ) || get_the_ID() !== get_queried_object_id() || doing_filter( 'get_the_excerpt' ) || post_password_required() ) {
			return $content;
		}
		wp_enqueue_style( 'megv-jb' );

		$id = get_the_ID();
		if ( 'publish' !== get_post_status( $id ) ) {
			$end = '<p class="megv-jb-notice">' . esc_html__( 'The application form appears when the job is published.', 'meg-careers' ) . '</p>';
		} elseif ( Jobs::details( $id )['open'] ) {
			$end = Form::render( $id );
		} else {
			$end = '<p class="megv-jb-notice megv-jb-closed" id="megv-jb-apply">' . esc_html__( 'This position is no longer accepting applications.', 'meg-careers' ) . '</p>';
		}

		return $this->facts( $id ) . $content . $end;
	}

	/**
	 * JobPosting data on open jobs.
	 */
	public function json_ld() {
		if ( ! is_singular( Jobs::TYPE ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return;
		}
		$d           = Jobs::details( $post->ID );
		$description = wp_kses(
			wpautop( strip_shortcodes( do_blocks( $post->post_content ) ) ),
			array_fill_keys( array( 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'h2', 'h3', 'h4' ), array() )
		);
		$locations   = get_the_terms( $post, Jobs::LOCATION );
		$name        = Settings::get( 'organization' );

		$data = Rules::job_posting(
			array(
				'title'        => wp_specialchars_decode( $post->post_title, ENT_QUOTES ),
				'description'  => trim( $description ),
				'posted'       => get_the_date( 'Y-m-d', $post ),
				'deadline'     => $d['deadline'],
				'open'         => $d['open'],
				'type'         => $d['type'],
				'mode'         => $d['mode'],
				'locality'     => is_array( $locations ) ? array_map( 'wp_specialchars_decode', wp_list_pluck( $locations, 'name' ) ) : '',
				'country'      => $d['country'],
				'organization' => $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'          => home_url( '/' ),
			)
		);
		if ( $data ) {
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Keep closed jobs out of search results.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function robots( $robots ) {
		if ( is_singular( Jobs::TYPE ) && ! Jobs::details( get_queried_object_id() )['open'] ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}
}
