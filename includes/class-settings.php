<?php
/**
 * Settings screen under Jobs.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION = 'megv_jb_settings';

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		return Rules::settings( get_option( self::OPTION, array() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Text of the consent checkbox.
	 *
	 * @return string
	 */
	public static function consent_text() {
		$text = self::get( 'consent_text' );
		if ( '' !== $text ) {
			return $text;
		}
		$days = (int) self::get( 'retention_days' );

		return sprintf(
			/* translators: %d: number of days applications are kept. */
			_n(
				'I agree that my details and CV are stored and used to assess my application. They are deleted after %d day.',
				'I agree that my details and CV are stored and used to assess my application. They are deleted after %d days.',
				$days,
				'meg-careers'
			),
			$days
		);
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'option_page_capability_megv_jb', array( Applications::class, 'capability' ) );
	}

	/**
	 * Menu entry.
	 */
	public function menu() {
		add_submenu_page(
			'edit.php?post_type=' . Jobs::TYPE,
			__( 'Careers settings', 'meg-careers' ),
			__( 'Settings', 'meg-careers' ),
			Applications::capability(),
			'megv-jb-settings',
			array( $this, 'page' )
		);
	}

	/**
	 * Register the option.
	 */
	public function register_setting() {
		register_setting(
			'megv_jb',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
	}

	/**
	 * Clean submitted settings.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		foreach ( array( 'cv_required', 'notify_admin', 'confirm_applicant', 'open_applications', 'delete_data' ) as $key ) {
			$input[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$current = self::all();
		foreach ( array(
			'cv_max_mb'      => array( 1, 10 ),
			'retention_days' => array( 1, 1095 ),
		) as $key => $range ) {
			$number = isset( $input[ $key ] ) ? Rules::whole( $input[ $key ], $range[0], $range[1] ) : null;
			if ( null === $number && isset( $input[ $key ] ) && function_exists( 'add_settings_error' ) ) {
				add_settings_error( 'megv_jb', 'megv_jb_' . $key, __( 'A number was not valid. The previous value was kept.', 'meg-careers' ) );
			}
			$input[ $key ] = null === $number ? $current[ $key ] : $number;
		}
		$input['organization'] = isset( $input['organization'] ) ? sanitize_text_field( $input['organization'] ) : '';
		$input['consent_text'] = isset( $input['consent_text'] ) ? sanitize_textarea_field( $input['consent_text'] ) : '';
		$input['recipients']   = isset( $input['recipients'] ) ? implode( ', ', Rules::recipients( $input['recipients'] ) ) : '';

		return Rules::settings( $input );
	}

	/**
	 * One checkbox row.
	 *
	 * @param array  $values Settings.
	 * @param string $key    Key.
	 * @param string $title  Row title.
	 * @param string $label  Checkbox label.
	 */
	private function checkbox( array $values, $key, $title, $label ) {
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[%3$s]" value="1" %4$s> %5$s</label></td></tr>',
			esc_html( $title ),
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			checked( $values[ $key ], 1, false ),
			esc_html( $label )
		);
	}

	/**
	 * Render the screen.
	 */
	public function page() {
		if ( ! current_user_can( Applications::capability() ) ) {
			return;
		}
		$v    = self::all();
		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Careers settings', 'meg-careers' ); ?></h1>
			<?php settings_errors(); ?>
			<p>
				<?php esc_html_e( 'Add the “Job openings” block or the shortcode [megv_careers] to a page to list your open positions.', 'meg-careers' ); ?>
			</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'megv_jb' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="megv-jb-org"><?php esc_html_e( 'Hiring organization', 'meg-careers' ); ?></label></th>
						<td>
							<input class="regular-text" id="megv-jb-org" type="text" maxlength="200" name="<?php echo esc_attr( $name ); ?>[organization]" value="<?php echo esc_attr( $v['organization'] ); ?>">
							<p class="description"><?php esc_html_e( 'Used in search engine data. Empty uses the site title.', 'meg-careers' ); ?></p>
						</td>
					</tr>
					<?php $this->checkbox( $v, 'open_applications', __( 'Open applications', 'meg-careers' ), __( 'Accept applications through the shortcode [megv_careers_apply], without a job', 'meg-careers' ) ); ?>
					<?php $this->checkbox( $v, 'cv_required', __( 'CV', 'meg-careers' ), __( 'Applicants must attach a CV', 'meg-careers' ) ); ?>
					<tr>
						<th scope="row"><label for="megv-jb-max"><?php esc_html_e( 'Largest CV file (MB)', 'meg-careers' ); ?></label></th>
						<td>
							<input class="small-text" id="megv-jb-max" type="number" min="1" max="10" step="1" name="<?php echo esc_attr( $name ); ?>[cv_max_mb]" value="<?php echo esc_attr( $v['cv_max_mb'] ); ?>">
							<p class="description">
								<?php
								/* translators: %s: server upload limit. */
								echo esc_html( sprintf( __( 'PDF, DOC and DOCX are accepted. The server upload limit is %s.', 'meg-careers' ), size_format( wp_max_upload_size() ) ) );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="megv-jb-days"><?php esc_html_e( 'Delete applications after (days)', 'meg-careers' ); ?></label></th>
						<td>
							<input class="small-text" id="megv-jb-days" type="number" min="1" max="1095" step="1" name="<?php echo esc_attr( $name ); ?>[retention_days]" value="<?php echo esc_attr( $v['retention_days'] ); ?>">
							<p class="description"><?php esc_html_e( 'Counted from the day the application was received. The application and its CV file are deleted permanently by a daily task.', 'meg-careers' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="megv-jb-consent"><?php esc_html_e( 'Consent text', 'meg-careers' ); ?></label></th>
						<td>
							<textarea class="large-text" rows="3" id="megv-jb-consent" maxlength="1000" name="<?php echo esc_attr( $name ); ?>[consent_text]" placeholder="<?php echo esc_attr( self::consent_text() ); ?>"><?php echo esc_textarea( $v['consent_text'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Empty uses the text shown in grey, which follows the retention period. A link to the privacy policy page is added when one is set.', 'meg-careers' ); ?></p>
						</td>
					</tr>
					<?php $this->checkbox( $v, 'notify_admin', __( 'Notification', 'meg-careers' ), __( 'Send an e-mail about each new application', 'meg-careers' ) ); ?>
					<tr>
						<th scope="row"><label for="megv-jb-to"><?php esc_html_e( 'Notify these addresses', 'meg-careers' ); ?></label></th>
						<td>
							<input class="regular-text" id="megv-jb-to" type="text" maxlength="500" name="<?php echo esc_attr( $name ); ?>[recipients]" value="<?php echo esc_attr( $v['recipients'] ); ?>">
							<p class="description"><?php esc_html_e( 'Up to five, separated by commas. Empty uses the site administration address.', 'meg-careers' ); ?></p>
						</td>
					</tr>
					<?php $this->checkbox( $v, 'confirm_applicant', __( 'Confirmation', 'meg-careers' ), __( 'Send the applicant an e-mail confirming receipt', 'meg-careers' ) ); ?>
					<?php $this->checkbox( $v, 'delete_data', __( 'Uninstall', 'meg-careers' ), __( 'Delete jobs, applications, CV files and settings when the plugin is deleted', 'meg-careers' ) ); ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
