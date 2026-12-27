<?php
/**
 * The application form: output, checks, spam limits.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Application form.
 */
class Form {

	const COOKIE  = 'megv_jb_client';
	const CEILING = 'megv_jb_ceiling';

	/**
	 * Outcome of a submission in this request.
	 *
	 * @var array|null
	 */
	private static $failed = null;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'handle' ), 5 );
	}

	/**
	 * Messages for problem codes.
	 *
	 * @param string $field Field.
	 * @param string $code  Code.
	 * @return string
	 */
	private static function message( $field, $code ) {
		$max = (int) Settings::get( 'cv_max_mb' );
		$all = array(
			'name.required'    => __( 'Enter your name.', 'meg-careers' ),
			'name.long'        => __( 'The name is too long.', 'meg-careers' ),
			'name.invalid'     => __( 'Enter your name without links or the characters < and >.', 'meg-careers' ),
			'email.required'   => __( 'Enter your e-mail address.', 'meg-careers' ),
			'email.long'       => __( 'The e-mail address is too long.', 'meg-careers' ),
			'email.invalid'    => __( 'Enter a valid e-mail address.', 'meg-careers' ),
			'phone.long'       => __( 'The phone number is too long.', 'meg-careers' ),
			'phone.invalid'    => __( 'Enter a phone number using digits, spaces and + ( ) - only.', 'meg-careers' ),
			'message.long'     => __( 'The cover letter is too long.', 'meg-careers' ),
			'consent.required' => __( 'Tick the box to agree before sending.', 'meg-careers' ),
			'cv.required'      => __( 'Attach your CV.', 'meg-careers' ),
			'cv.type'          => __( 'Attach a PDF, DOC or DOCX file.', 'meg-careers' ),
			'cv.empty'         => __( 'The file is empty.', 'meg-careers' ),
			/* translators: %d: megabytes. */
			'cv.size'          => sprintf( __( 'The file is larger than %d MB.', 'meg-careers' ), $max ),
			'cv.content'       => __( 'The file content does not match its type.', 'meg-careers' ),
			'cv.active'        => __( 'The file contains macros, scripts or attachments. Save it as a plain PDF and try again.', 'meg-careers' ),
			'cv.upload'        => __( 'The file could not be uploaded. Try again.', 'meg-careers' ),
		);
		return isset( $all[ $field . '.' . $code ] ) ? $all[ $field . '.' . $code ] : __( 'Check this field.', 'meg-careers' );
	}

	/**
	 * Largest file that can arrive, in bytes.
	 *
	 * @return int
	 */
	private static function max_bytes() {
		return (int) min( (int) Settings::get( 'cv_max_mb' ) * MB_IN_BYTES, wp_max_upload_size() );
	}

	/**
	 * A posted text value.
	 *
	 * @param string $key       Field.
	 * @param bool   $multiline Keep line breaks.
	 * @return string
	 */
	private function posted( $key, $multiline = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in handle(); sanitized below.
		$value = isset( $_POST[ 'megv_jb_' . $key ] ) && is_string( $_POST[ 'megv_jb_' . $key ] ) ? wp_unslash( $_POST[ 'megv_jb_' . $key ] ) : '';
		$value = $multiline ? sanitize_textarea_field( str_replace( "\r\n", "\n", $value ) ) : sanitize_text_field( $value );

		// The e-mail must be checked as typed, not silently altered.
		if ( 'email' === $key ) {
			$value = trim( $value );
		}
		return $value;
	}

	/**
	 * Handle a submission.
	 */
	public function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Marker only; the nonce is checked below.
		if ( ! isset( $_GET['megv_jb_apply'], $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		nocache_headers();

		// PHP drops the whole request when it is larger than post_max_size.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$job_id       = absint( wp_unslash( $_GET['megv_jb_apply'] ) );
			self::$failed = array(
				'job_id' => $job_id > 1 ? $job_id : 0,
				'values' => array(),
				'fields' => array(),
				'notice' => __( 'The file is too large to upload. Choose a smaller one.', 'meg-careers' ),
			);
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Digits only; the nonce is checked below.
		$job_id = isset( $_POST['megv_jb_position'] ) ? Rules::id( wp_unslash( $_POST['megv_jb_position'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only.
		if ( ! $job_id && ( ! isset( $_POST['megv_jb_position'] ) || '0' !== $_POST['megv_jb_position'] ) ) {
			return;
		}
		$values = array(
			'name'    => $this->posted( 'name' ),
			'email'   => $this->posted( 'email' ),
			'phone'   => $this->posted( 'phone' ),
			'message' => $this->posted( 'message', true ),
			'consent' => '1' === $this->posted( 'consent' ),
		);
		$stamp  = $this->posted( 'stamp' );
		$fail   = static function ( $notice, $fields = array() ) use ( $job_id, $values, $stamp ) {
			self::$failed = array(
				'job_id' => $job_id,
				'stamp'  => $stamp,
				'values' => $values,
				'fields' => $fields,
				'notice' => $notice,
			);
		};

		if ( ! isset( $_POST['megv_jb_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['megv_jb_nonce'] ), 'megv_jb_apply_' . $job_id ) ) {
			$fail( __( 'The page was open for too long. Choose your file again and send the form once more.', 'meg-careers' ) );
			return;
		}

		if ( $job_id ? ! Jobs::accepts( $job_id ) : ! Settings::get( 'open_applications' ) ) {
			$fail( __( 'This position is not accepting applications.', 'meg-careers' ) );
			return;
		}

		// Honeypot: answer as if it worked and keep nothing.
		if ( '' !== $this->posted( 'website' ) ) {
			$this->finish( false );
		}

		/**
		 * Seconds a person needs at least to fill the form in.
		 */
		$min   = (int) apply_filters( 'megv_jb_min_fill_seconds', 3 );
		$state = Rules::stamp_state( $stamp, $job_id, wp_salt( 'nonce' ), time(), $min, DAY_IN_SECONDS );
		if ( 'fast' === $state ) {
			$fail( __( 'The form was sent too quickly. Wait a few seconds, choose your file again and send it once more.', 'meg-careers' ) );
			return;
		}
		if ( 'ok' !== $state ) {
			$fail( __( 'The page was open for too long. Choose your file again and send the form once more.', 'meg-careers' ) );
			return;
		}

		$fields = Rules::field_problems( $values );
		$file   = $this->read_upload();
		if ( '' !== $file['problem'] ) {
			$fields['cv'] = $file['problem'];
		} elseif ( '' === $file['name'] && Settings::get( 'cv_required' ) ) {
			$fields['cv'] = 'required';
		}
		if ( $fields ) {
			$messages = array();
			foreach ( $fields as $field => $code ) {
				$messages[ $field ] = self::message( $field, $code );
			}
			$fail( __( 'Your application was not sent. Check the marked fields.', 'meg-careers' ), $messages );
			return;
		}

		$email = strtolower( $values['email'] );

		// One submission at a time reads and raises the counters.
		if ( ! $this->lock( true ) ) {
			$fail( __( 'Your application could not be saved. Try again later.', 'meg-careers' ) );
			return;
		}

		// The very same application again (a double send or a replay) is stored once.
		$repeat = 'megv_jb_r_' . wp_hash( implode( "\n", array( $job_id, $email, $values['name'], $values['phone'], $values['message'], hash( 'sha256', $file['bytes'] ) ) ) );
		if ( Applications::get( (int) get_transient( $repeat ) ) ) {
			$this->lock( false );
			$this->finish( false );
		}

		$refusal = $this->take_slot();
		if ( '' !== $refusal ) {
			$this->lock( false );
			$fail( 'site' === $refusal ? __( 'We cannot take more applications at the moment. Please try again later.', 'meg-careers' ) : __( 'Too many applications were sent. Try again tomorrow.', 'meg-careers' ) );
			return;
		}

		$stored = '';
		if ( '' !== $file['name'] ) {
			$stored = Storage::save( $file['bytes'] );
			if ( '' === $stored ) {
				$this->lock( false );
				$fail( __( 'Your application could not be saved. Try again later.', 'meg-careers' ) );
				return;
			}
		}

		$id = Applications::create(
			array(
				'job_id'       => $job_id,
				'job_title'    => $job_id ? wp_specialchars_decode( get_post_field( 'post_title', $job_id ), ENT_QUOTES ) : '',
				'status'       => 'new',
				'name'         => $values['name'],
				'email'        => $email,
				'phone'        => $values['phone'],
				'message'      => $values['message'],
				'cv_file'      => $stored,
				'cv_name'      => $file['name'],
				'cv_size'      => strlen( $file['bytes'] ),
				'consent_at'   => gmdate( 'Y-m-d H:i:s' ),
				'consent_text' => Settings::consent_text(),
			)
		);
		if ( ! $id ) {
			Storage::delete( $stored );
			$this->lock( false );
			$fail( __( 'Your application could not be saved. Try again later.', 'meg-careers' ) );
			return;
		}
		set_transient( $repeat, $id, DAY_IN_SECONDS );

		// Confirmations are counted per address, so the form cannot be used to flood a mailbox.
		// The application itself is stored and announced to the site in every case.
		$confirm = self::count_up( 'm' . wp_hash( $email ), (int) apply_filters( 'megv_jb_limit_mail_per_email', 3 ), DAY_IN_SECONDS );
		$this->lock( false );

		$app = Applications::get( $id );
		Mailer::notify_admin( $app );
		$this->finish( $confirm && Mailer::confirm_applicant( $app ) );
	}

	/**
	 * Take or release the database lock of this site.
	 *
	 * @param bool $take Take it.
	 * @return bool False only when another request holds it for too long.
	 */
	private function lock( $take ) {
		global $wpdb;

		$name = 'megv_jb_' . md5( $wpdb->prefix );
		if ( $take ) {
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return '0' !== (string) $result;
	}

	/**
	 * A counter with a fixed window.
	 *
	 * @param string $key    Key.
	 * @param int    $limit  Largest count, 0 for no limit.
	 * @param int    $window Seconds.
	 * @param bool   $add    Count this one when there is room.
	 * @return bool Whether there is room.
	 */
	private static function count_up( $key, $limit, $window, $add = true ) {
		if ( $limit <= 0 ) {
			return true;
		}
		$name  = 'megv_jb_l_' . $key;
		$state = get_transient( $name );
		if ( ! is_array( $state ) || $state['until'] <= time() ) {
			$state = array(
				'used'  => 0,
				'until' => time() + $window,
			);
		}
		if ( $state['used'] >= $limit ) {
			return false;
		}
		if ( $add ) {
			++$state['used'];
			set_transient( $name, $state, max( 1, $state['until'] - time() ) );
		}
		return true;
	}

	/**
	 * Redirect to the confirmation, so that reloading does not send twice.
	 *
	 * @param bool $mailed Whether a confirmation e-mail went out.
	 */
	private function finish( $mailed ) {
		$url = remove_query_arg( array( 'megv_jb_apply', 'megv_jb_sent' ) );
		wp_safe_redirect( add_query_arg( 'megv_jb_sent', $mailed ? 'mail' : '1', $url ) . '#megv-jb-apply', 303 );
		exit;
	}

	/**
	 * The uploaded CV.
	 *
	 * @return array name, bytes, problem.
	 */
	private function read_upload() {
		$out = array(
			'name'    => '',
			'bytes'   => '',
			'problem' => '',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Nonce checked in handle(); every member is checked here.
		$file = isset( $_FILES['megv_jb_cv'] ) ? $_FILES['megv_jb_cv'] : null;
		if ( ! $file || ! isset( $file['error'], $file['name'], $file['tmp_name'] ) || is_array( $file['error'] ) || UPLOAD_ERR_NO_FILE === $file['error'] ) {
			return $out;
		}
		if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] ) {
			$out['problem'] = 'size';
			return $out;
		}
		if ( UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$out['problem'] = 'upload';
			return $out;
		}
		if ( filesize( $file['tmp_name'] ) > self::max_bytes() ) {
			$out['problem'] = 'size';
			return $out;
		}

		$out['name'] = sanitize_file_name( wp_unslash( $file['name'] ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The request's own temporary file.
		$out['bytes'] = (string) file_get_contents( $file['tmp_name'] );
		$mime         = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = new \finfo( FILEINFO_MIME_TYPE );
			$mime  = (string) $finfo->buffer( $out['bytes'] );
		}
		$out['problem'] = Rules::file_problem( $out['name'], $out['bytes'], $mime, self::max_bytes() );

		return $out;
	}

	/**
	 * Count this submission. Nothing typed into the form and no network address is used to
	 * refuse it, so nobody can shut out another person by naming them. A signed-in user is
	 * counted by account, a guest by a cookie, and guests together against a wide ceiling.
	 *
	 * @return string Empty when accepted, otherwise own|site.
	 */
	private function take_slot() {
		$user = get_current_user_id();
		if ( $user ) {
			$own = 'u' . $user;
		} else {
			$client = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
			if ( ! preg_match( '/^[a-f0-9]{32}$/D', $client ) ) {
				$client = bin2hex( random_bytes( 16 ) );
				setcookie( self::COOKIE, $client, time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
			$own = 'c' . wp_hash( $client );
		}

		$limits = array(
			'own' => array( $own, (int) apply_filters( 'megv_jb_limit_per_browser', 5 ), DAY_IN_SECONDS ),
		);
		// Signed-in users are not held up by what guests send.
		if ( ! $user ) {
			$limits['hour'] = array( 'hour', (int) apply_filters( 'megv_jb_limit_site_hour', 60 ), HOUR_IN_SECONDS );
			$limits['day']  = array( 'day', (int) apply_filters( 'megv_jb_limit_site_day', 300 ), DAY_IN_SECONDS );
		}
		foreach ( $limits as $kind => $limit ) {
			if ( ! self::count_up( $limit[0], $limit[1], $limit[2], false ) ) {
				if ( 'own' === $kind ) {
					return 'own';
				}
				set_transient( self::CEILING, time(), 7 * DAY_IN_SECONDS );
				return 'site';
			}
		}
		foreach ( $limits as $limit ) {
			self::count_up( $limit[0], $limit[1], $limit[2] );
		}
		return '';
	}

	/**
	 * The form, or the confirmation.
	 *
	 * @param int $job_id Job, 0 for an open application.
	 * @return string
	 */
	public static function render( $job_id ) {
		static $rendered = array();
		if ( isset( $rendered[ $job_id ] ) && doing_filter( 'get_the_excerpt' ) ) {
			return '';
		}
		$rendered[ $job_id ] = true;

		wp_enqueue_style( 'megv-jb' );
		wp_enqueue_script( 'megv-jb' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$sent = isset( $_GET['megv_jb_sent'] ) ? sanitize_key( wp_unslash( $_GET['megv_jb_sent'] ) ) : '';
		if ( '' !== $sent ) {
			$text = __( 'Thank you. Your application has been received.', 'meg-careers' );
			if ( 'mail' === $sent ) {
				$text .= ' ' . __( 'A confirmation is on its way to your e-mail address.', 'meg-careers' );
			}
			return '<div class="megv-jb-apply" id="megv-jb-apply"><p class="megv-jb-notice megv-jb-success" role="status">' . esc_html( $text ) . '</p></div>';
		}

		$failed = self::$failed && self::$failed['job_id'] === $job_id ? self::$failed : null;
		$value  = static function ( $key ) use ( $failed ) {
			return $failed && isset( $failed['values'][ $key ] ) ? $failed['values'][ $key ] : '';
		};
		$errors = $failed ? $failed['fields'] : array();

		// A corrected form keeps the time it was first shown.
		$stamp = $failed && isset( $failed['stamp'] ) ? $failed['stamp'] : '';
		if ( ! in_array( Rules::stamp_state( $stamp, $job_id, wp_salt( 'nonce' ), time(), 0, DAY_IN_SECONDS ), array( 'ok' ), true ) ) {
			$stamp = Rules::stamp( $job_id, time(), wp_salt( 'nonce' ) );
		}

		$consent = esc_html( Settings::consent_text() );
		$policy  = get_privacy_policy_url();
		if ( $policy ) {
			$consent .= ' <a href="' . esc_url( $policy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'meg-careers' ) . '</a>';
		}

		$max      = self::max_bytes();
		$required = (bool) Settings::get( 'cv_required' );
		$uid      = 'megv-jb-' . $job_id;

		$attrs = static function ( $key ) use ( $errors, $uid ) {
			return isset( $errors[ $key ] ) ? ' aria-invalid="true" aria-describedby="' . esc_attr( $uid . '-' . $key . '-error' ) . '"' : '';
		};
		$error = static function ( $key ) use ( $errors, $uid ) {
			return '<span class="megv-jb-error" id="' . esc_attr( $uid . '-' . $key . '-error' ) . '" data-megv-jb-error="' . esc_attr( $key ) . '">' . ( isset( $errors[ $key ] ) ? esc_html( $errors[ $key ] ) : '' ) . '</span>';
		};
		$input = static function ( $key, $type, $label, $max_length, $needed, $autocomplete ) use ( $uid, $value, $attrs, $error ) {
			return sprintf(
				'<p class="megv-jb-row form-row"><label for="%1$s-%2$s">%3$s</label><input class="input-text" id="%1$s-%2$s" name="megv_jb_%2$s" type="%4$s" maxlength="%5$d" autocomplete="%6$s" value="%7$s"%8$s%9$s>%10$s</p>',
				esc_attr( $uid ),
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $type ),
				(int) $max_length,
				esc_attr( $autocomplete ),
				esc_attr( $value( $key ) ),
				$needed ? ' required' : '',
				$attrs( $key ),
				$error( $key )
			);
		};

		$action = add_query_arg( 'megv_jb_apply', $job_id ? $job_id : 1, remove_query_arg( array( 'megv_jb_sent', 'megv_jb_apply' ) ) ) . '#megv-jb-apply';

		ob_start();
		?>
		<div class="megv-jb-apply" id="megv-jb-apply">
			<h2 class="megv-jb-heading"><?php echo esc_html( $job_id ? __( 'Apply for this position', 'meg-careers' ) : __( 'Send an open application', 'meg-careers' ) ); ?></h2>
			<?php if ( $failed ) : ?>
				<p class="megv-jb-notice megv-jb-failed" role="alert"><?php echo esc_html( $failed['notice'] ); ?></p>
			<?php endif; ?>
			<form class="megv-jb-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $action ); ?>"
				data-max="<?php echo esc_attr( $max ); ?>"
				data-type-error="<?php echo esc_attr( self::message( 'cv', 'type' ) ); ?>"
				data-size-error="<?php echo esc_attr( self::message( 'cv', 'size' ) ); ?>"
				data-sending="<?php esc_attr_e( 'Sending…', 'meg-careers' ); ?>">
				<?php wp_nonce_field( 'megv_jb_apply_' . $job_id, 'megv_jb_nonce', false ); ?>
				<input type="hidden" name="megv_jb_position" value="<?php echo esc_attr( $job_id ); ?>">
				<input type="hidden" name="megv_jb_stamp" value="<?php echo esc_attr( $stamp ); ?>">
				<p class="megv-jb-hp" aria-hidden="true">
					<label><?php esc_html_e( 'Leave this field empty', 'meg-careers' ); ?> <input type="text" name="megv_jb_website" tabindex="-1" autocomplete="off"></label>
				</p>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped above.
				echo $input( 'name', 'text', __( 'Full name', 'meg-careers' ), Rules::MAX_NAME, true, 'name' );
				echo $input( 'email', 'email', __( 'E-mail address', 'meg-careers' ), Rules::MAX_EMAIL, true, 'email' );
				echo $input( 'phone', 'tel', __( 'Phone (optional)', 'meg-careers' ), Rules::MAX_PHONE, false, 'tel' );
				?>
				<p class="megv-jb-row form-row">
					<label for="<?php echo esc_attr( $uid ); ?>-message"><?php esc_html_e( 'Cover letter (optional)', 'meg-careers' ); ?></label>
					<textarea class="input-text" id="<?php echo esc_attr( $uid ); ?>-message" name="megv_jb_message" rows="6" maxlength="<?php echo esc_attr( Rules::MAX_MESSAGE ); ?>"<?php echo $attrs( 'message' ); ?>><?php echo esc_textarea( $value( 'message' ) ); ?></textarea>
					<?php echo $error( 'message' ); ?>
				</p>
				<p class="megv-jb-row form-row">
					<label for="<?php echo esc_attr( $uid ); ?>-cv"><?php echo esc_html( $required ? __( 'CV', 'meg-careers' ) : __( 'CV (optional)', 'meg-careers' ) ); ?></label>
					<input id="<?php echo esc_attr( $uid ); ?>-cv" name="megv_jb_cv" type="file" accept=".pdf,.doc,.docx"<?php echo $required ? ' required' : ''; ?><?php echo $attrs( 'cv' ); ?>>
					<span class="megv-jb-hint">
						<?php
						/* translators: %s: size limit. */
						echo esc_html( sprintf( __( 'PDF, DOC or DOCX, up to %s. No photo, date of birth or marital status is needed.', 'meg-careers' ), size_format( $max ) ) );
						?>
					</span>
					<?php echo $error( 'cv' ); ?>
				</p>
				<p class="megv-jb-row megv-jb-consent form-row">
					<label><input name="megv_jb_consent" type="checkbox" value="1" required<?php echo $value( 'consent' ) ? ' checked' : ''; ?><?php echo $attrs( 'consent' ); ?>> <span><?php echo $consent; ?></span></label>
					<?php echo $error( 'consent' ); ?>
				</p>
				<?php // phpcs:enable ?>
				<p class="megv-jb-row"><button type="submit" class="megv-jb-submit button wp-element-button"><?php esc_html_e( 'Send application', 'meg-careers' ); ?></button></p>
			</form>
		</div>
		<?php
		// No blank lines: the_content must not add paragraphs inside the form.
		return preg_replace( '/>\s+</', '><', (string) ob_get_clean() );
	}
}
