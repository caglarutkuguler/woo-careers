<?php
/**
 * The application queue: list, one application, CV download. Administrators only.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
class Admin {

	const PAGE = 'megv-jb-applications';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_megv_jb_cv', array( $this, 'download' ) );
		add_action( 'admin_post_megv_jb_save', array( $this, 'save' ) );
		add_action( 'admin_post_megv_jb_bulk', array( $this, 'bulk' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MEGV_JB_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . Jobs::TYPE . '&page=megv-jb-settings' ) ) . '">' . esc_html__( 'Settings', 'meg-careers' ) . '</a>' );
		return $links;
	}

	/**
	 * Address of the queue.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg(
			array(
				'post_type' => Jobs::TYPE,
				'page'      => self::PAGE,
			) + $args,
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Menu entry with the number of new applications.
	 */
	public function menu() {
		$count = current_user_can( Applications::capability() ) ? Applications::new_count() : 0;
		$label = __( 'Applications', 'meg-careers' );
		if ( $count ) {
			$label .= sprintf( ' <span class="awaiting-mod"><span class="pending-count">%s</span></span>', esc_html( number_format_i18n( $count ) ) );
		}
		add_submenu_page( 'edit.php?post_type=' . Jobs::TYPE, __( 'Job applications', 'meg-careers' ), $label, Applications::capability(), self::PAGE, array( $this, 'page' ) );
	}

	/**
	 * Stop unless the current user may manage applications.
	 */
	private function require_capability() {
		if ( ! current_user_can( Applications::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see job applications.', 'meg-careers' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * A date in the site's format.
	 *
	 * @param string $date MySQL date.
	 * @return string
	 */
	private function date( $date ) {
		return mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date );
	}

	/**
	 * Download link for a CV.
	 *
	 * @param array  $app   Application.
	 * @param string $label Link text.
	 * @return string
	 */
	private function cv_link( array $app, $label ) {
		if ( '' === $app['cv_file'] ) {
			return '—';
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=megv_jb_cv&application=' . $app['id'] ), 'megv_jb_cv_' . $app['id'] );

		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Send a CV to an authorised user.
	 */
	public function download() {
		$this->require_capability();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::id() accepts digits only; nonce checked.
		$id = isset( $_GET['application'] ) ? Rules::id( wp_unslash( $_GET['application'] ) ) : 0;
		check_admin_referer( 'megv_jb_cv_' . $id );

		$app   = Applications::get( $id );
		$bytes = $app && $app['cv_file'] ? Storage::read( $app['cv_file'] ) : false;
		if ( false === $bytes ) {
			wp_die( esc_html__( 'The CV file is missing or cannot be read.', 'meg-careers' ), '', array( 'response' => 404 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="cv-' . $id . '.' . Rules::extension( $app['cv_name'] ) . '"; filename*=UTF-8\'\'' . rawurlencode( $app['cv_name'] ) );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- File download.
		exit;
	}

	/**
	 * Save status and notes.
	 */
	public function save() {
		$this->require_capability();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::id() accepts digits only; nonce checked.
		$id = isset( $_POST['application'] ) ? Rules::id( wp_unslash( $_POST['application'] ) ) : 0;
		check_admin_referer( 'megv_jb_save_' . $id );

		if ( ! Applications::get( $id ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( isset( $_POST['megv_jb_delete'] ) ) {
			wp_delete_post( $id, true );
			wp_safe_redirect( self::url( array( 'done' => 'deleted' ) ) );
			exit;
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( in_array( $status, Rules::STATUSES, true ) ) {
			update_post_meta( $id, '_megv_jb_status', $status );
		}
		$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		update_post_meta( $id, '_megv_jb_notes', wp_slash( $notes ) );

		wp_safe_redirect(
			self::url(
				array(
					'application' => $id,
					'done'        => 'saved',
				)
			)
		);
		exit;
	}

	/**
	 * Bulk status change or deletion.
	 */
	public function bulk() {
		$this->require_capability();
		check_admin_referer( 'megv_jb_bulk' );

		$action = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
		$ids    = isset( $_POST['ids'] ) ? array_map( array( Rules::class, 'id' ), (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::id() accepts digits only; nonce checked.
		$done   = '';
		foreach ( array_slice( $ids, 0, 100 ) as $id ) {
			if ( ! Applications::get( $id ) ) {
				continue;
			}
			if ( 'delete' === $action ) {
				wp_delete_post( $id, true );
				$done = 'deleted';
			} elseif ( in_array( $action, Rules::STATUSES, true ) ) {
				update_post_meta( $id, '_megv_jb_status', $action );
				$done = 'saved';
			}
		}
		wp_safe_redirect( self::url( $done ? array( 'done' => $done ) : array() ) );
		exit;
	}

	/**
	 * The screen.
	 */
	public function page() {
		$this->require_capability();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::id() accepts digits only; nonce checked.
		$id   = isset( $_GET['application'] ) ? Rules::id( wp_unslash( $_GET['application'] ) ) : 0;
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable

		echo '<div class="wrap">';
		if ( 'saved' === $done || 'deleted' === $done ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( 'saved' === $done ? __( 'Saved.', 'meg-careers' ) : __( 'Deleted.', 'meg-careers' ) ) );
		}
		if ( $id ) {
			$this->one( $id );
		} else {
			$this->queue();
		}
		echo '</div>';
	}

	/**
	 * One application.
	 *
	 * @param int $id Application.
	 */
	private function one( $id ) {
		$app = Applications::get( $id );
		echo '<h1>' . esc_html__( 'Job application', 'meg-careers' ) . '</h1><p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All applications', 'meg-careers' ) . '</a></p>';
		if ( ! $app ) {
			echo '<p>' . esc_html__( 'This application no longer exists.', 'meg-careers' ) . '</p>';
			return;
		}
		$rows = array(
			__( 'Position', 'meg-careers' )     => '' !== $app['job_title'] ? $app['job_title'] : __( 'Open application', 'meg-careers' ),
			__( 'Received', 'meg-careers' )     => $this->date( $app['received'] ),
			__( 'Name', 'meg-careers' )         => $app['name'],
			__( 'E-mail', 'meg-careers' )       => $app['email'],
			__( 'Phone', 'meg-careers' )        => $app['phone'],
			__( 'Cover letter', 'meg-careers' ) => $app['message'],
			__( 'Consent', 'meg-careers' )      => $this->date( get_date_from_gmt( $app['consent_at'] ) ) . "\n" . $app['consent_text'],
		);
		echo '<table class="form-table"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td style="overflow-wrap:anywhere">' . nl2br( esc_html( '' !== $value ? $value : '—' ) ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'CV', 'meg-careers' ) . '</th><td style="overflow-wrap:anywhere">';
		/* translators: 1: file name, 2: file size. */
		echo wp_kses_post( $this->cv_link( $app, sprintf( __( 'Download %1$s (%2$s)', 'meg-careers' ), $app['cv_name'], size_format( (int) $app['cv_size'] ) ) ) );
		echo '</td></tr></tbody></table>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="megv_jb_save">
			<input type="hidden" name="application" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( 'megv_jb_save_' . $id ); ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="megv-jb-status"><?php esc_html_e( 'Status', 'meg-careers' ); ?></label></th>
					<td><select id="megv-jb-status" name="status">
						<?php foreach ( Applications::statuses() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $app['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td>
				</tr>
				<tr>
					<th scope="row"><label for="megv-jb-notes"><?php esc_html_e( 'Internal notes', 'meg-careers' ); ?></label></th>
					<td>
						<textarea class="large-text" rows="5" id="megv-jb-notes" name="notes"><?php echo esc_textarea( $app['notes'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'The applicant receives these notes if they ask for a copy of their data.', 'meg-careers' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<?php submit_button( __( 'Save', 'meg-careers' ), 'primary', 'megv_jb_update', false ); ?>
				<?php submit_button( __( 'Delete application and CV', 'meg-careers' ), 'delete', 'megv_jb_delete', false, array( 'onclick' => 'return window.confirm(' . wp_json_encode( __( 'Delete permanently? This cannot be undone.', 'meg-careers' ) ) . ');' ) ); ?>
			</p>
		</form>
		<?php
	}

	/**
	 * The list.
	 */
	private function queue() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable

		$meta = array( 'relation' => 'AND' );
		if ( in_array( $status, Rules::STATUSES, true ) ) {
			$meta[] = array(
				'key'   => '_megv_jb_status',
				'value' => $status,
			);
		}
		if ( '' !== $search ) {
			$any = array( 'relation' => 'OR' );
			foreach ( array( 'name', 'email', 'job_title' ) as $key ) {
				$any[] = array(
					'key'     => '_megv_jb_' . $key,
					'value'   => $search,
					'compare' => 'LIKE',
				);
			}
			$meta[] = $any;
		}
		$query    = new \WP_Query(
			array(
				'post_type'      => Applications::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'paged'          => $paged,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery -- Small private post type.
				'meta_query'     => $meta,
			)
		);
		$statuses = Applications::statuses();
		?>
		<h1><?php esc_html_e( 'Job applications', 'meg-careers' ); ?></h1>
		<?php
		$reached = (int) get_transient( Form::CEILING );
		if ( $reached ) {
			/* translators: %s: date and time. */
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( sprintf( __( 'The site-wide limit on applications was reached on %s, and further ones were refused for a while. This can be spam.', 'meg-careers' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $reached ) ) ) );
		}
		?>
		<p>
			<?php
			$days = (int) Settings::get( 'retention_days' );
			/* translators: %d: days. */
			echo esc_html( sprintf( _n( 'Applications are deleted %d day after they arrive.', 'Applications are deleted %d days after they arrive.', $days, 'meg-careers' ), $days ) );
			?>
		</p>
		<form method="get">
			<input type="hidden" name="post_type" value="<?php echo esc_attr( Jobs::TYPE ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<p class="search-box">
				<label class="screen-reader-text" for="megv-jb-s"><?php esc_html_e( 'Search applications', 'meg-careers' ); ?></label>
				<input type="search" id="megv-jb-s" name="s" value="<?php echo esc_attr( $search ); ?>">
				<label class="screen-reader-text" for="megv-jb-filter"><?php esc_html_e( 'Status', 'meg-careers' ); ?></label>
				<select id="megv-jb-filter" name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'meg-careers' ); ?></option>
					<?php foreach ( $statuses as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Search applications', 'meg-careers' ), '', '', false ); ?>
			</p>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="megv_jb_bulk">
			<?php wp_nonce_field( 'megv_jb_bulk' ); ?>
			<div class="tablenav top">
				<div class="alignleft actions bulkactions">
					<label class="screen-reader-text" for="megv-jb-bulk"><?php esc_html_e( 'Bulk action', 'meg-careers' ); ?></label>
					<select id="megv-jb-bulk" name="bulk">
						<option value=""><?php esc_html_e( 'Bulk actions', 'meg-careers' ); ?></option>
						<?php foreach ( $statuses as $key => $label ) : ?>
							<?php /* translators: %s: status. */ ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( sprintf( __( 'Set status: %s', 'meg-careers' ), $label ) ); ?></option>
						<?php endforeach; ?>
						<option value="delete"><?php esc_html_e( 'Delete permanently', 'meg-careers' ); ?></option>
					</select>
					<?php submit_button( __( 'Apply', 'meg-careers' ), 'action', '', false, array( 'onclick' => 'return "delete" !== document.getElementById("megv-jb-bulk").value || window.confirm(' . wp_json_encode( __( 'Delete permanently? This cannot be undone.', 'meg-careers' ) ) . ');' ) ); ?>
				</div>
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => max( 1, $query->max_num_pages ),
							)
						)
					);
					?>
				</div>
			</div>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr>
					<td class="manage-column column-cb check-column"><input type="checkbox" aria-label="<?php esc_attr_e( 'Select all', 'meg-careers' ); ?>"></td>
					<th scope="col" class="column-primary"><?php esc_html_e( 'Applicant', 'meg-careers' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Position', 'meg-careers' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'meg-careers' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Received', 'meg-careers' ); ?></th>
					<th scope="col"><?php esc_html_e( 'CV', 'meg-careers' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				if ( ! $query->posts ) {
					echo '<tr><td colspan="6">' . esc_html__( 'No applications found.', 'meg-careers' ) . '</td></tr>';
				}
				foreach ( $query->posts as $id ) :
					$app = Applications::get( $id );
					?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $app['name'] ); ?>"></th>
						<td class="column-primary">
							<strong><a href="<?php echo esc_url( self::url( array( 'application' => $id ) ) ); ?>"><?php echo esc_html( $app['name'] ); ?></a></strong>
							<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Show more details', 'meg-careers' ); ?></span></button>
						</td>
						<td data-colname="<?php esc_attr_e( 'Position', 'meg-careers' ); ?>"><?php echo esc_html( '' !== $app['job_title'] ? $app['job_title'] : __( 'Open application', 'meg-careers' ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Status', 'meg-careers' ); ?>"><?php echo esc_html( $statuses[ $app['status'] ] ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Received', 'meg-careers' ); ?>"><?php echo esc_html( $this->date( $app['received'] ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'CV', 'meg-careers' ); ?>"><?php echo wp_kses_post( $this->cv_link( $app, __( 'Download', 'meg-careers' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</form>
		<?php
	}
}
