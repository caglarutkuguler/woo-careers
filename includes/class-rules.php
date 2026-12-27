<?php
/**
 * Decisions that need no WordPress: openness, field and file checks, structured data.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Pure rules.
 */
class Rules {

	const MAX_NAME    = 100;
	const MAX_EMAIL   = 190;
	const MAX_PHONE   = 40;
	const MAX_MESSAGE = 5000;

	const EMPLOYMENT_TYPES = array( 'FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'OTHER' );
	const WORK_MODES       = array( 'onsite', 'hybrid', 'remote' );
	const STATUSES         = array( 'new', 'reviewing', 'interview', 'offer', 'hired', 'rejected' );
	const CV_EXTENSIONS    = array( 'pdf', 'doc', 'docx' );

	/**
	 * A whole number written with digits only, inside a range. Anything else (sign, exponent,
	 * decimal, INF, NAN, letters, array) is null.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Smallest.
	 * @param int   $max   Largest.
	 * @return int|null
	 */
	public static function whole( $value, $min, $max ) {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^\d{1,15}$/D', $value ) ) ) {
			return null;
		}
		$value = (int) $value;

		return $value >= $min && $value <= $max ? $value : null;
	}

	/**
	 * A record number, 0 when it is not one.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function id( $value ) {
		return (int) self::whole( $value, 1, 999999999999999 );
	}

	/**
	 * An ordinary address. Quoted forms are refused: they can carry commas and angle brackets
	 * that a mail library reads as further recipients.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function plain_email( $email ) {
		return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE ) && ! preg_match( '/[\s"(),:;<>\[\]\\\\]/', $email );
	}

	/**
	 * Signed time at which a form was shown.
	 *
	 * @param int    $job_id Job, 0 for an open application.
	 * @param int    $time   Unix time.
	 * @param string $secret Site secret.
	 * @return string
	 */
	public static function stamp( $job_id, $time, $secret ) {
		return $time . '.' . hash_hmac( 'sha256', 'megv_jb|' . (int) $job_id . '|' . (int) $time, $secret );
	}

	/**
	 * Check a form stamp.
	 *
	 * @param mixed  $stamp  Submitted value.
	 * @param int    $job_id Job.
	 * @param string $secret Site secret.
	 * @param int    $now    Unix time.
	 * @param int    $min    Seconds a person needs at least.
	 * @param int    $max    Seconds it stays valid.
	 * @return string ok|bad|fast|old.
	 */
	public static function stamp_state( $stamp, $job_id, $secret, $now, $min, $max ) {
		if ( ! is_string( $stamp ) || ! preg_match( '/^(\d{1,12})\.[a-f0-9]{64}$/D', $stamp, $m ) ) {
			return 'bad';
		}
		if ( ! hash_equals( self::stamp( $job_id, (int) $m[1], $secret ), $stamp ) ) {
			return 'bad';
		}
		$age = $now - (int) $m[1];
		if ( $age > $max || $age < 0 ) {
			return 'old';
		}
		return $age < $min ? 'fast' : 'ok';
	}

	/**
	 * Whether the stored retention period can be trusted. Nothing is deleted on schedule when
	 * it cannot.
	 *
	 * @param mixed $stored Stored settings.
	 * @return bool
	 */
	public static function retention_readable( $stored ) {
		if ( ! is_array( $stored ) ) {
			return false;
		}
		return ! array_key_exists( 'retention_days', $stored ) || null !== self::whole( $stored['retention_days'], 1, 1095 );
	}

	/**
	 * Whether a date is a real YYYY-MM-DD date.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function valid_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A job takes applications until the end of its closing day unless it was closed by hand.
	 *
	 * @param bool   $closed   Closed by hand.
	 * @param string $deadline Closing day, or empty.
	 * @param string $today    Today in the site time zone.
	 * @return bool
	 */
	public static function is_open( $closed, $deadline, $today ) {
		if ( $closed ) {
			return false;
		}
		return ! self::valid_date( $deadline ) || $deadline >= $today;
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Check the application fields.
	 *
	 * @param array $in name, email, phone, message, consent.
	 * @return array Field => problem code.
	 */
	public static function field_problems( array $in ) {
		$out = array();
		foreach ( array(
			'name'    => self::MAX_NAME,
			'email'   => self::MAX_EMAIL,
			'phone'   => self::MAX_PHONE,
			'message' => self::MAX_MESSAGE,
		) as $key => $max ) {
			$value = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? trim( $in[ $key ] ) : '';
			if ( '' === $value ) {
				if ( 'name' === $key || 'email' === $key ) {
					$out[ $key ] = 'required';
				}
			} elseif ( self::length( $value ) > $max ) {
				$out[ $key ] = 'long';
			} elseif ( 'email' === $key && ! self::plain_email( $value ) ) {
				$out[ $key ] = 'invalid';
			} elseif ( 'phone' === $key && ! self::valid_phone( $value ) ) {
				$out[ $key ] = 'invalid';
			} elseif ( 'name' === $key && preg_match( '~://|www\.|[<>]~i', $value ) ) {
				$out[ $key ] = 'invalid';
			}
		}
		if ( empty( $in['consent'] ) ) {
			$out['consent'] = 'required';
		}
		return $out;
	}

	/**
	 * Digits with the usual separators, 5 to 20 digits.
	 *
	 * @param string $phone Phone.
	 * @return bool
	 */
	public static function valid_phone( $phone ) {
		if ( ! preg_match( '~^\+?[0-9 ().\/-]+$~D', $phone ) ) {
			return false;
		}
		$digits = strlen( preg_replace( '/\D/', '', $phone ) );
		return $digits >= 5 && $digits <= 20;
	}

	/**
	 * Extension of a file name, lower case.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public static function extension( $name ) {
		$dot = strrpos( (string) $name, '.' );
		return false === $dot ? '' : strtolower( substr( $name, $dot + 1 ) );
	}

	/**
	 * Check a CV: extension, size, signature, detected type and obvious active content.
	 * This is not a virus scan.
	 *
	 * @param string $name  Uploaded file name.
	 * @param string $bytes File content.
	 * @param string $mime  Type detected from the content, empty when detection is not available.
	 * @param int    $max   Size limit in bytes.
	 * @return string Empty when accepted, otherwise empty|type|size|content|active.
	 */
	public static function file_problem( $name, $bytes, $mime, $max ) {
		$ext  = self::extension( $name );
		$size = strlen( $bytes );
		if ( ! in_array( $ext, self::CV_EXTENSIONS, true ) ) {
			return 'type';
		}
		if ( 0 === $size ) {
			return 'empty';
		}
		if ( $size > $max ) {
			return 'size';
		}

		$signatures = array(
			'pdf'  => '%PDF-',
			'doc'  => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
			'docx' => "PK\x03\x04",
		);
		$types      = array(
			'pdf'  => array( 'application/pdf' ),
			'doc'  => array( 'application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/cdfv2', 'application/cdfv2-unknown', 'application/cdfv2-corrupt' ),
			'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
		);

		if ( 0 !== strncmp( $bytes, $signatures[ $ext ], strlen( $signatures[ $ext ] ) ) ) {
			return 'content';
		}
		if ( '' !== $mime && ! in_array( strtolower( $mime ), $types[ $ext ], true ) ) {
			return 'content';
		}

		if ( 'docx' === $ext ) {
			// Names inside a ZIP archive are stored uncompressed.
			if ( false === strpos( $bytes, 'word/document.xml' ) ) {
				return 'content';
			}
			if ( false !== stripos( $bytes, 'vbaProject.bin' ) ) {
				return 'active';
			}
		} elseif ( 'doc' === $ext ) {
			// Stream names in a compound file are UTF-16LE.
			if ( false !== strpos( $bytes, implode( "\0", str_split( '_VBA_PROJECT' ) ) ) ) {
				return 'active';
			}
		} elseif ( preg_match( '~/(JavaScript|Launch|EmbeddedFile)(?![A-Za-z])~', $bytes ) ) {
			return 'active';
		}

		return '';
	}

	/**
	 * Whether any text is left without the tags.
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	private static function has_text( $html ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- The class runs without WordPress in tests.
		return '' !== trim( str_replace( '&nbsp;', ' ', strip_tags( (string) $html ) ) );
	}

	/**
	 * Valid e-mail addresses from a comma separated list, at most five.
	 *
	 * @param string $text Comma separated list.
	 * @return string[]
	 */
	public static function recipients( $text ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $text ) as $address ) {
			if ( '' !== $address && self::plain_email( $address ) ) {
				$out[] = $address;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 5 );
	}

	/**
	 * Settings with every key present and in range.
	 *
	 * @param mixed $in Stored or submitted settings.
	 * @return array
	 */
	public static function settings( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array(
			'organization'      => '',
			'cv_required'       => 1,
			'cv_max_mb'         => 5,
			'consent_text'      => '',
			'retention_days'    => 180,
			'notify_admin'      => 1,
			'recipients'        => '',
			'confirm_applicant' => 1,
			'open_applications' => 0,
			'delete_data'       => 0,
		);
		foreach ( $out as $key => $default ) {
			if ( ! array_key_exists( $key, $in ) || ! is_scalar( $in[ $key ] ) ) {
				continue;
			}
			if ( ! is_int( $default ) ) {
				$out[ $key ] = trim( (string) $in[ $key ] );
				continue;
			}
			$limits = array(
				'cv_max_mb'      => array( 1, 10 ),
				'retention_days' => array( 1, 1095 ),
			);
			$range  = isset( $limits[ $key ] ) ? $limits[ $key ] : array( 0, 1 );
			$number = self::whole( $in[ $key ], $range[0], $range[1] );
			if ( null !== $number ) {
				$out[ $key ] = $number;
			}
		}
		return $out;
	}

	/**
	 * JobPosting data built only from what was entered. Null when the job is closed or lacks
	 * what search engines require (title, description and a place or a remote country).
	 *
	 * @param array $job title, description, posted, deadline, open, type, mode, locality, country, organization, url.
	 * @return array|null
	 */
	public static function job_posting( array $job ) {
		$job += array_fill_keys( array( 'title', 'description', 'posted', 'deadline', 'open', 'type', 'mode', 'locality', 'country', 'organization', 'url' ), '' );

		if ( ! $job['open'] || '' === $job['title'] || ! self::has_text( $job['description'] ) || '' === $job['organization'] || '' === $job['posted'] ) {
			return null;
		}
		$country = preg_match( '/^[A-Z]{2}$/D', $job['country'] ) ? $job['country'] : '';

		$data = array(
			'@context'           => 'https://schema.org/',
			'@type'              => 'JobPosting',
			'title'              => $job['title'],
			'description'        => $job['description'],
			'datePosted'         => $job['posted'],
			'hiringOrganization' => array(
				'@type'  => 'Organization',
				'name'   => $job['organization'],
				'sameAs' => $job['url'],
			),
			'directApply'        => true,
		);

		if ( 'remote' === $job['mode'] ) {
			if ( '' === $country ) {
				return null;
			}
			$data['jobLocationType']               = 'TELECOMMUTE';
			$data['applicantLocationRequirements'] = array(
				'@type' => 'Country',
				'name'  => $country,
			);
		} else {
			$places = array();
			foreach ( (array) $job['locality'] as $locality ) {
				if ( '' === $locality ) {
					continue;
				}
				$address = array(
					'@type'           => 'PostalAddress',
					'addressLocality' => $locality,
				);
				if ( '' !== $country ) {
					$address['addressCountry'] = $country;
				}
				$places[] = array(
					'@type'   => 'Place',
					'address' => $address,
				);
			}
			if ( ! $places ) {
				return null;
			}
			$data['jobLocation'] = 1 === count( $places ) ? $places[0] : $places;
		}

		if ( in_array( $job['type'], self::EMPLOYMENT_TYPES, true ) ) {
			$data['employmentType'] = $job['type'];
		}
		if ( self::valid_date( $job['deadline'] ) ) {
			$data['validThrough'] = $job['deadline'] . 'T23:59:59';
		}
		return $data;
	}
}
