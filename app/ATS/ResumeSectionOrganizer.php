<?php
/**
 * Ada Theme - Resume Section Organizer
 *
 * @package AdaTheme\ATS
 * @author Billy Wilcosky
 * @since 2.3.1
 */

namespace AdaTheme\ATS;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Organize parsed resume text into recruiter-facing sections.
 */
class ResumeSectionOrganizer {

	/**
	 * Organize resume text into Beginning, Work Experience, Education, and Other.
	 *
	 * @param string $text Parsed resume text.
	 * @return array Section map with decoded plain text.
	 */
	public static function organize( $text ) {
		$sections = self::empty_sections();
		$text     = self::normalize_text( $text );

		if ( '' === $text ) {
			return $sections;
		}

		$text   = self::reconstruct_resume_text( $text );
		$blocks = self::split_into_heading_blocks( $text );
		if ( empty( $blocks ) ) {
			$sections['beginning'] = self::format_block_text( $text, 'beginning', '' );
			return $sections;
		}

		$current_bucket     = 'beginning';
		$seen_major_section = false;

		foreach ( $blocks as $block ) {
			$bucket = $current_bucket;

			if ( ! empty( $block['bucket'] ) ) {
				if ( 'beginning' === $block['bucket'] && $seen_major_section ) {
					$bucket = 'other';
				} else {
					$bucket = $block['bucket'];
				}

				if ( in_array( $bucket, array( 'experience', 'education', 'other' ), true ) ) {
					$seen_major_section = true;
				}

				$current_bucket = $bucket;
			}

			$formatted = self::format_block_text( $block['text'], $bucket, isset( $block['heading'] ) ? $block['heading'] : '' );
			if ( '' === $formatted ) {
				continue;
			}

			if ( '' !== $sections[ $bucket ] ) {
				$sections[ $bucket ] .= "\n\n";
			}
			$sections[ $bucket ] .= $formatted;
		}

		if ( '' === $sections['beginning'] && '' === $sections['experience'] && '' === $sections['education'] && '' === $sections['other'] ) {
			$sections['beginning'] = self::format_block_text( $text, 'beginning', '' );
		}

		return $sections;
	}

	/**
	 * Decode stored resume text for display.
	 *
	 * @param string $text Stored parsed resume text.
	 * @return string
	 */
	public static function normalize_display_text( $text ) {
		return self::normalize_text( $text );
	}

	/**
	 * Empty section payload.
	 *
	 * @return array
	 */
	private static function empty_sections() {
		return array(
			'beginning'  => '',
			'experience' => '',
			'education'  => '',
			'other'      => '',
		);
	}

	/**
	 * Decode entities, strip control characters, and normalize whitespace.
	 *
	 * @param string $text Raw or stored resume text.
	 * @return string
	 */
	private static function normalize_text( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $text );
		$text = preg_replace( '/[^\S\n]+/', ' ', $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( (string) $text );
	}

	/**
	 * Rebuild flattened stored resumes into readable lines.
	 *
	 * @param string $text Normalized resume text.
	 * @return string
	 */
	private static function reconstruct_resume_text( $text ) {
		$matches = self::find_heading_matches( $text );
		$text    = self::break_headings_onto_lines( $text, $matches );
		$text    = self::reconstruct_contact_header( $text );
		$text    = self::reconstruct_section_bodies( $text );
		$text    = self::reflow_wrapped_lines( $text );

		return trim( $text );
	}

	/**
	 * Put detected headings on their own lines.
	 *
	 * @param string $text    Resume text.
	 * @param array  $matches Heading matches from the original text.
	 * @return string
	 */
	private static function break_headings_onto_lines( $text, $matches ) {
		if ( empty( $matches ) ) {
			return $text;
		}

		$out    = '';
		$cursor = 0;
		$length = strlen( $text );

		foreach ( $matches as $match ) {
			$out .= substr( $text, $cursor, $match['offset'] - $cursor );
			if ( '' !== $out && ! preg_match( '/\n[ \t]*$/', $out ) ) {
				$out .= "\n";
			}

			$out   .= trim( substr( $text, $match['offset'], $match['length'] ), " \t\n\r:" );
			$cursor = $match['offset'] + $match['length'];

			while ( $cursor < $length && ( ' ' === $text[ $cursor ] || "\t" === $text[ $cursor ] ) ) {
				$cursor++;
			}

			if ( $cursor < $length && "\n" !== $text[ $cursor ] ) {
				$out .= "\n";
			}
		}

		$out .= substr( $text, $cursor );

		return $out;
	}

	/**
	 * Split a flattened contact header into name, location, email, phone, and URL lines.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function reconstruct_contact_header( $text ) {
		$heading_offset = self::first_heading_offset( $text );
		$header         = ( null === $heading_offset ) ? $text : substr( $text, 0, $heading_offset );
		$rest           = ( null === $heading_offset ) ? '' : substr( $text, $heading_offset );
		$header         = trim( $header );

		if ( '' === $header ) {
			return $text;
		}

		$lines = array();
		foreach ( preg_split( "/\n/", $header ) as $header_line ) {
			$header_line = trim( $header_line );
			if ( '' === $header_line ) {
				continue;
			}

			foreach ( self::split_contact_line( $header_line ) as $part ) {
				$lines[] = $part;
			}
		}

		if ( empty( $lines ) ) {
			return $text;
		}

		$header = implode( "\n", $lines );
		if ( '' === $rest ) {
			return $header;
		}

		return $header . "\n" . ltrim( $rest );
	}

	/**
	 * Split one contact line into name, location, email, phone, and URL parts.
	 *
	 * @param string $line Contact line.
	 * @return array
	 */
	private static function split_contact_line( $line ) {
		$working  = $line;
		$email    = '';
		$phone    = '';
		$url      = '';
		$location = '';
		$parts    = array();

		if ( preg_match( '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i', $working, $match ) ) {
			$email   = $match[0];
			$working = trim( str_replace( $email, ' ', $working ) );
		}

		if ( preg_match( '/(?<!\d)(?:\(\d{3}\)\s*\d{3}[-.\s]?\d{4}|\+\d{1,3}[-.\s]?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}|\d{3}[-.\s]+\d{3}[-.\s]+\d{4}|\d{10})(?!\d)/', $working, $match ) ) {
			$phone   = $match[0];
			$working = trim( str_replace( $phone, ' ', $working ) );
		}

		if ( preg_match( '/\b(?:https?:\/\/|www\.)[^\s]+|\b(?:linkedin\.com|github\.com)\/[^\s]+/i', $working, $match ) ) {
			$url     = $match[0];
			$working = trim( str_replace( $url, ' ', $working ) );
		}

		$working = trim( preg_replace( '/\s+/', ' ', $working ) );
		$split   = self::split_trailing_location( $working );
		if ( 2 === count( $split ) ) {
			$working  = $split[0];
			$location = $split[1];
		}

		if ( '' !== $working ) {
			$parts[] = $working;
		}
		if ( '' !== $location ) {
			$parts[] = $location;
		}
		if ( '' !== $email ) {
			$parts[] = $email;
		}
		if ( '' !== $phone ) {
			$parts[] = $phone;
		}
		if ( '' !== $url ) {
			$parts[] = $url;
		}

		return ! empty( $parts ) ? $parts : array( $line );
	}

	/**
	 * Rebuild flattened skills, experience, and education bodies.
	 *
	 * @param string $text Resume text with headings already lined.
	 * @return string
	 */
	private static function reconstruct_section_bodies( $text ) {
		$blocks = self::split_into_heading_blocks( $text );
		if ( empty( $blocks ) ) {
			return $text;
		}

		$rebuilt = array();
		foreach ( $blocks as $block ) {
			$heading = isset( $block['heading'] ) ? $block['heading'] : '';
			$body    = $block['text'];
			if ( '' !== $heading && 0 === stripos( $body, $heading ) ) {
				$body = trim( substr( $body, strlen( $heading ) ) );
			}

			if ( self::is_skills_heading( $heading ) ) {
				$body = self::split_skill_phrases( $body );
			} elseif ( 'experience' === $block['bucket'] ) {
				$body = self::split_experience_jobs( $body );
			} elseif ( 'education' === $block['bucket'] ) {
				$body = self::split_education_entries( $body );
			}

			if ( '' !== $heading ) {
				$rebuilt[] = trim( $heading . ( '' !== $body ? "\n" . $body : '' ) );
			} elseif ( '' !== $body ) {
				$rebuilt[] = $body;
			}
		}

		return implode( "\n", $rebuilt );
	}

	/**
	 * Split a flattened skills list into one phrase per line.
	 *
	 * @param string $text Skills body.
	 * @return string
	 */
	private static function split_skill_phrases( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return $text;
		}

		if ( false !== strpos( $text, "\n" ) ) {
			$flat = trim( preg_replace( '/\s+/', ' ', $text ) );
			if ( ! preg_match( '/[,;|]/', $flat ) ) {
				return $text;
			}
			$text = $flat;
		}

		if ( preg_match( '/[,;|]/', $text ) ) {
			$parts = self::split_delimited_skills( $text );
			if ( ! empty( $parts ) ) {
				return implode( "\n", $parts );
			}
		}

		$tokens = preg_split( '/\s+/', $text );
		$lines  = array();
		$phrase = array();

		foreach ( $tokens as $token ) {
			if ( ! empty( $phrase ) && self::token_starts_skill_phrase( $token ) && ! self::skill_token_continues_phrase( $phrase, $token ) ) {
				$lines[] = implode( ' ', $phrase );
				$phrase  = array();
			}

			$phrase[] = $token;
		}

		if ( ! empty( $phrase ) ) {
			$lines[] = implode( ' ', $phrase );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Whether a token can begin a new skill phrase.
	 *
	 * @param string $token Skill token.
	 * @return bool
	 */
	private static function token_starts_skill_phrase( $token ) {
		return (bool) preg_match( '/^[A-Z0-9]/', $token );
	}

	/**
	 * Whether the next skill token belongs with the current phrase.
	 *
	 * @param array  $phrase Current skill tokens.
	 * @param string $token  Next token.
	 * @return bool
	 */
	private static function skill_token_continues_phrase( $phrase, $token ) {
		$last = $phrase[ count( $phrase ) - 1 ];

		if ( preg_match( '/^(and|or|of|for|&)$/i', $token ) || preg_match( '/^(and|or|of|for|&)$/i', $last ) ) {
			return true;
		}

		if ( preg_match( '/^[a-z]/', $token ) ) {
			return true;
		}

		if ( preg_match( '/^[A-Z0-9]+(?:\/[A-Z0-9]+)*$/', $token ) ) {
			return true;
		}

		$suffixes = array( 'workspace', 'sheets', 'office', 'suite', 'studio', 'online' );
		if ( in_array( strtolower( $token ), $suffixes, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Break flattened experience text around locations, dates, and bullets.
	 *
	 * @param string $text Experience body.
	 * @return string
	 */
	private static function split_experience_jobs( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return $text;
		}

		$text = self::break_flattened_bullets( $text );
		$text = preg_replace( '/\s+(' . self::date_range_pattern() . ')/u', "\n$1", $text );
		$text = preg_replace( '/(' . self::date_range_pattern() . ')\s+(?!-)/u', "$1\n", $text );

		$lines = preg_split( "/\n/", $text );
		$out   = array();
		$count = count( $lines );
		for ( $i = 0; $i < $count; $i++ ) {
			$line = trim( $lines[ $i ] );
			if ( '' === $line ) {
				continue;
			}

			$next = '';
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$next = trim( $lines[ $j ] );
				if ( '' !== $next ) {
					break;
				}
			}

			foreach ( self::split_glued_experience_line( $line, $next ) as $part ) {
				$out[] = $part;
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Split a bullet that still has the next job header attached.
	 *
	 * @param string $line Current experience line.
	 * @param string $next Next non-empty experience line.
	 * @return array
	 */
	private static function split_glued_experience_line( $line, $next ) {
		if ( preg_match( '/^(- .*[.!?])\s+([A-Z].+)$/', $line, $match ) ) {
			$next_is_date = ( '' !== $next && preg_match( '/^' . self::date_range_pattern() . '$/u', $next ) );
			$job_parts    = self::split_experience_line( $match[2] );
			if ( self::looks_like_job_header( $match[2] ) && ( $next_is_date || count( $job_parts ) > 1 ) ) {
				return array_merge( array( $match[1] ), $job_parts );
			}
		}

		return self::split_experience_line( $line );
	}

	/**
	 * Whether leftover bullet text looks like the next job header.
	 *
	 * @param string $text Candidate job header.
	 * @return bool
	 */
	private static function looks_like_job_header( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text || preg_match( '/^[-•]\s+/', $text ) ) {
			return false;
		}

		if ( preg_match( '/^(then|and|also|after|later|next)\b/i', $text ) ) {
			return false;
		}

		$tokens     = preg_split( '/\s+/', $text );
		$title_like = 0;
		foreach ( $tokens as $token ) {
			if ( preg_match( '/^(?:&|of|and|the)$/i', $token ) ) {
				continue;
			}
			if ( preg_match( '/^[A-Z0-9]/', $token ) ) {
				$title_like++;
				continue;
			}
			return false;
		}

		return $title_like >= 2;
	}

	/**
	 * Split one experience line into title, location, and date parts.
	 *
	 * @param string $line Experience line.
	 * @return array
	 */
	private static function split_experience_line( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || preg_match( '/^[-•]\s+/', $line ) ) {
			return array( $line );
		}

		$dates = self::date_range_pattern();
		if ( preg_match( '/^' . $dates . '$/u', $line ) ) {
			return array( $line );
		}

		if ( preg_match( '/^(.*\S)\s+(' . self::trailing_location_pattern() . ')\s+(' . $dates . ')$/u', $line, $match ) ) {
			return array( trim( $match[1] ), $match[2], $match[3] );
		}

		if ( preg_match( '/^(.*\S)\s+(' . $dates . ')$/u', $line, $match ) ) {
			$parts   = self::split_trailing_location( $match[1] );
			$parts[] = $match[2];
			return $parts;
		}

		$month_or_dash = '/(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?|[–\-])\.?\s*$/iu';
		if ( preg_match( '/^(.*\S)\s+((?:19|20)\d{2})$/', $line, $match ) && ! preg_match( $month_or_dash, $match[1] ) ) {
			$parts   = self::split_trailing_location( $match[1] );
			$parts[] = $match[2];
			return $parts;
		}

		return self::split_trailing_location( $line );
	}

	/**
	 * Split a trailing city/state or Remote off a non-bullet line.
	 *
	 * @param string $line Resume line.
	 * @return array
	 */
	private static function split_trailing_location( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || preg_match( '/^[-•]\s+/', $line ) ) {
			return array( $line );
		}

		if ( preg_match( '/(?:^|\s)(' . self::trailing_location_pattern() . ')$/', $line, $match ) ) {
			$location = $match[1];
			$before   = trim( substr( $line, 0, strlen( $line ) - strlen( $location ) ) );
			if ( '' === $before ) {
				return array( $line );
			}

			return array( $before, $location );
		}

		return array( $line );
	}

	/**
	 * Trailing location alternatives, longest city forms first.
	 *
	 * @return string
	 */
	private static function trailing_location_pattern() {
		$city   = '[A-Z][A-Za-z\'\-]+';
		$prefix = '(?:New|San|Los|Las|St\.?|Saint|Fort|Mount|Mt\.?|Lake|North|South|East|West|Santa|Port|Cape|Palm|El)';
		$cities = 'Salt Lake City|Kansas City|Oklahoma City|Jersey City|Colorado Springs|Virginia Beach|Long Beach|Myrtle Beach|Huntington Beach|Miami Beach|Newport Beach|Boca Raton|Chapel Hill|Ann Arbor|Des Moines|Baton Rouge|Little Rock|Grand Rapids|Sioux Falls|Cedar Rapids|West Palm Beach|College Station|Palo Alto|Iowa City|Carson City';

		return 'Remote|REMOTE|(?:' . $cities . '),\s*[A-Z]{2}|' . $prefix . '\s+' . $city . '(?:\s+' . $city . ')?,\s*[A-Z]{2}|' . $city . ',\s*[A-Z]{2}';
	}

	/**
	 * Split comma-separated skills without breaking parenthetical lists.
	 *
	 * @param string $text Skills body.
	 * @return array
	 */
	private static function split_delimited_skills( $text ) {
		$parts   = array();
		$current = '';
		$depth   = 0;
		$chars   = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $chars ) ) {
			return array( trim( $text ) );
		}

		foreach ( $chars as $char ) {
			if ( '(' === $char ) {
				$depth++;
			} elseif ( ')' === $char && $depth > 0 ) {
				$depth--;
			}

			if ( 0 === $depth && ( ',' === $char || ';' === $char || '|' === $char ) ) {
				$part = trim( $current );
				if ( '' !== $part ) {
					$parts[] = $part;
				}
				$current = '';
				continue;
			}

			$current .= $char;
		}

		$part = trim( $current );
		if ( '' !== $part ) {
			$parts[] = $part;
		}

		return $parts;
	}

	/**
	 * Break flattened education text into degree, school, and year lines.
	 *
	 * @param string $text Education body.
	 * @return string
	 */
	private static function split_education_entries( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return $text;
		}

		$lines = preg_split( "/\n/", $text );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			foreach ( self::split_education_line( $line ) as $part ) {
				$out[] = $part;
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Split one flattened education line into degree, school, and year.
	 *
	 * @param string $text Education line.
	 * @return array
	 */
	private static function split_education_line( $text ) {
		$text = trim( (string) $text );
		if ( preg_match_all( '/\b(?:19|20)\d{2}\b/', $text, $years ) && count( $years[0] ) > 1 ) {
			$chunks = preg_split( '/(?<=\b(?:19|20)\d{2})\s+(?=[A-Z])/', $text );
			$lines  = array();
			foreach ( (array) $chunks as $chunk ) {
				foreach ( self::split_single_education_entry( $chunk ) as $part ) {
					$lines[] = $part;
				}
			}
			return $lines;
		}

		return self::split_single_education_entry( $text );
	}

	/**
	 * Split one education entry into degree, school, and year.
	 *
	 * @param string $text Education entry.
	 * @return array
	 */
	private static function split_single_education_entry( $text ) {
		$text = trim( (string) $text );
		if ( preg_match( '/^(.*?)\s+((?:19|20)\d{2})$/', $text, $match ) ) {
			$before = trim( $match[1] );
			$year   = $match[2];
			$school = self::split_trailing_school( $before );
			if ( 2 === count( $school ) ) {
				$lines = array();
				if ( '' !== $school[0] ) {
					$lines[] = $school[0];
				}
				$lines[] = $school[1];
				$lines[] = $year;
				return $lines;
			}

			return array( $before, $year );
		}

		return array( $text );
	}

	/**
	 * Split a trailing school name off an education line.
	 *
	 * @param string $text Education text without the year.
	 * @return array
	 */
	private static function split_trailing_school( $text ) {
		$text = trim( (string) $text );
		if ( preg_match( '/\b((?:University|College|Institute|School)\s+of(?:\s+the)?\s+[A-Z].+)$/', $text, $match, PREG_OFFSET_CAPTURE ) ) {
			$school = trim( $match[1][0] );
			$degree = trim( substr( $text, 0, (int) $match[1][1] ) );
			if ( '' !== $degree && '' !== $school ) {
				return array( $degree, $school );
			}
		}

		if ( ! preg_match( '/\b(University|College|Institute|School|Academy|Conservatory)$/', $text, $match, PREG_OFFSET_CAPTURE ) ) {
			return array( $text );
		}

		$suffix_offset = (int) $match[0][1];
		$before_suffix = trim( substr( $text, 0, $suffix_offset ) );
		$suffix        = $match[1][0];
		if ( '' === $before_suffix ) {
			return array( $text );
		}

		$words       = preg_split( '/\s+/', $before_suffix );
		$school_words = array();
		while ( ! empty( $words ) && count( $school_words ) < 3 ) {
			$candidate = $words[ count( $words ) - 1 ];
			if ( self::is_degree_abbreviation( $candidate ) || ! preg_match( '/^[A-Z][A-Za-z.\-]*$/', $candidate ) ) {
				break;
			}
			array_unshift( $school_words, array_pop( $words ) );
		}

		if ( empty( $school_words ) ) {
			return array( $text );
		}

		if ( count( $school_words ) > 1 && self::is_education_field_word( $school_words[0] ) ) {
			$words[] = array_shift( $school_words );
		}

		$degree = trim( implode( ' ', $words ) );
		$school = trim( implode( ' ', $school_words ) . ' ' . $suffix );
		if ( '' === $degree ) {
			return array( $text );
		}

		return array( $degree, $school );
	}

	/**
	 * Whether a token is a degree abbreviation such as B.A. or BSN.
	 *
	 * @param string $word Candidate word.
	 * @return bool
	 */
	private static function is_degree_abbreviation( $word ) {
		return (bool) preg_match( '/^(?:A\.?A\.?|B\.?A\.?|B\.?S\.?|B\.?S\.?N\.?|M\.?A\.?|M\.?S\.?|Ph\.?D\.?|MBA|BSN)$/i', $word );
	}

	/**
	 * Whether a word is more likely a degree or major than a school name.
	 *
	 * @param string $word Candidate word.
	 * @return bool
	 */
	private static function is_education_field_word( $word ) {
		return in_array(
			strtolower( $word ),
			array(
				'bachelor',
				'master',
				'associate',
				'doctor',
				'science',
				'sciences',
				'arts',
				'art',
				'business',
				'design',
				'engineering',
				'nursing',
				'education',
				'computer',
				'communications',
				'psychology',
				'biology',
				'chemistry',
				'mathematics',
				'accounting',
				'finance',
				'marketing',
				'economics',
				'history',
				'english',
				'fine',
				'applied',
				'public',
				'health',
				'information',
				'administration',
			),
			true
		);
	}

	/**
	 * Month-year date range used on resume job headers.
	 *
	 * @return string
	 */
	private static function date_range_pattern() {
		$month = '(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\.?';
		$year  = '(?:19|20)\d{2}';
		return '(?:' . $month . '\s+' . $year . '\s*[–\-]\s*(?:' . $month . '\s+' . $year . '|Present|Current)|' . $year . '\s*[–\-]\s*(?:' . $year . '|Present|Current))';
	}

	/**
	 * Offset of the first detected heading.
	 *
	 * @param string $text Resume text.
	 * @return int|null
	 */
	private static function first_heading_offset( $text ) {
		$matches = self::find_heading_matches( $text );
		if ( empty( $matches ) ) {
			return null;
		}

		return $matches[0]['offset'];
	}

	/**
	 * Whether a heading is a skills label.
	 *
	 * @param string $heading Heading label.
	 * @return bool
	 */
	private static function is_skills_heading( $heading ) {
		$heading = strtolower( trim( (string) $heading ) );
		return in_array( $heading, array( 'skills', 'technical skills', 'skills and abilities', 'core competencies' ), true );
	}

	/**
	 * Split resume text into heading blocks.
	 *
	 * @param string $text Normalized resume text.
	 * @return array
	 */
	private static function split_into_heading_blocks( $text ) {
		$matches = self::find_heading_matches( $text );
		if ( empty( $matches ) ) {
			return array();
		}

		$blocks = array();
		$first  = $matches[0];

		if ( $first['offset'] > 0 ) {
			$prefix = trim( substr( $text, 0, $first['offset'] ) );
			if ( '' !== $prefix ) {
				$blocks[] = array(
					'bucket'  => '',
					'heading' => '',
					'text'    => $prefix,
				);
			}
		}

		$count = count( $matches );
		for ( $i = 0; $i < $count; $i++ ) {
			$start = $matches[ $i ]['offset'];
			$end   = ( $i + 1 < $count ) ? $matches[ $i + 1 ]['offset'] : strlen( $text );
			$chunk = trim( substr( $text, $start, $end - $start ) );

			if ( '' === $chunk ) {
				continue;
			}

			$blocks[] = array(
				'bucket'  => $matches[ $i ]['bucket'],
				'heading' => $matches[ $i ]['label'],
				'text'    => $chunk,
			);
		}

		return $blocks;
	}

	/**
	 * Find non-overlapping resume headings in document order.
	 *
	 * @param string $text Normalized resume text.
	 * @return array
	 */
	private static function find_heading_matches( $text ) {
		$candidates         = array();
		$require_line_start = substr_count( $text, "\n" ) >= 3;

		foreach ( self::get_heading_variants() as $heading ) {
			$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $heading['label'], '/' ) . '(?![\p{L}\p{N}])[ \t]*:?/u';
			if ( ! preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}

			foreach ( $found[0] as $match ) {
				$label  = $match[0];
				$offset = (int) $match[1];
				if ( $require_line_start && ! self::heading_is_at_line_start( $text, $offset ) ) {
					continue;
				}

				if ( self::heading_has_modifier_before( $text, $offset ) ) {
					continue;
				}

				if ( self::heading_has_connector_after( $text, $offset + strlen( $label ) ) ) {
					continue;
				}

				$candidates[] = array(
					'offset' => $offset,
					'length' => strlen( $label ),
					'bucket' => $heading['bucket'],
					'label'  => trim( $label, " \t\n\r:" ),
				);
			}
		}

		usort(
			$candidates,
			function ( $left, $right ) {
				if ( $left['length'] === $right['length'] ) {
					return $left['offset'] - $right['offset'];
				}
				return $right['length'] - $left['length'];
			}
		);

		$selected = array();
		foreach ( $candidates as $candidate ) {
			if ( self::heading_overlaps( $candidate, $selected ) ) {
				continue;
			}
			$selected[] = $candidate;
		}

		usort(
			$selected,
			function ( $left, $right ) {
				return $left['offset'] - $right['offset'];
			}
		);

		return $selected;
	}

	/**
	 * Whether a heading begins at the start of a line.
	 *
	 * @param string $text   Resume text.
	 * @param int    $offset Heading offset.
	 * @return bool
	 */
	private static function heading_is_at_line_start( $text, $offset ) {
		if ( 0 === $offset ) {
			return true;
		}

		return (bool) preg_match( '/\n[ \t]*$/', substr( $text, 0, $offset ) );
	}

	/**
	 * Reject headings that are part of a larger noun phrase, such as "Higher Education".
	 *
	 * @param string $text   Resume text.
	 * @param int    $offset Heading offset.
	 * @return bool
	 */
	private static function heading_has_modifier_before( $text, $offset ) {
		if ( $offset <= 0 ) {
			return false;
		}

		$before = substr( $text, 0, $offset );
		if ( ! preg_match( '/([\p{L}\p{N}.]+)\s*$/u', $before, $match ) ) {
			return false;
		}

		$word = strtolower( $match[1] );
		return in_array(
			$word,
			array(
				'higher',
				'further',
				'continuing',
				'related',
				'relevant',
				'prior',
				'previous',
				'additional',
				'formal',
				'college',
				'customer',
				'communication',
				'technical',
				'work',
				'professional',
				'employment',
			),
			true
		);
	}

	/**
	 * Whether a candidate heading overlaps an already chosen longer heading.
	 *
	 * @param array $candidate Candidate heading.
	 * @param array $selected  Chosen headings.
	 * @return bool
	 */
	private static function heading_overlaps( $candidate, $selected ) {
		$candidate_end = $candidate['offset'] + $candidate['length'];

		foreach ( $selected as $existing ) {
			$existing_end = $existing['offset'] + $existing['length'];
			if ( $candidate['offset'] < $existing_end && $candidate_end > $existing['offset'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Reject short headings that continue as a phrase, such as "Experience with Excel".
	 *
	 * @param string $text   Resume text.
	 * @param int    $offset Offset immediately after the heading match.
	 * @return bool
	 */
	private static function heading_has_connector_after( $text, $offset ) {
		$after = ltrim( substr( $text, $offset ) );
		if ( '' === $after ) {
			return false;
		}

		return (bool) preg_match( '/^(with|in|of|for|to|as|and|or|is|are|was|were|has|have|can|will|plays|matters)\b/i', $after );
	}

	/**
	 * Heading labels and buckets, including ALL CAPS variants.
	 *
	 * @return array
	 */
	private static function get_heading_variants() {
		$map = array(
			'beginning'  => array(
				'Professional Summary',
				'Professional Profile',
				'Skills and Abilities',
				'Core Competencies',
				'Technical Skills',
				'About Me',
				'Introduction',
				'Objective',
				'Summary',
				'Skills',
			),
			'experience' => array(
				'Professional Experience',
				'Employment History',
				'Work Experience',
				'Work History',
				'Experience',
			),
			'education'  => array(
				'Education and Training',
				'Academic Background',
				'Education',
			),
			'other'      => array(
				'Certifications',
				'Publications',
				'References',
				'Volunteer',
				'Interests',
				'Languages',
				'Projects',
				'Awards',
				'Qualifications',
				'Extras',
			),
		);

		$variants = array();
		foreach ( $map as $bucket => $labels ) {
			foreach ( $labels as $label ) {
				$variants[] = array(
					'label'  => $label,
					'bucket' => $bucket,
				);

				$upper = strtoupper( $label );
				if ( $upper !== $label ) {
					$variants[] = array(
						'label'  => $upper,
						'bucket' => $bucket,
					);
				}
			}
		}

		return $variants;
	}

	/**
	 * Format one resume block for display.
	 *
	 * @param string $text    Block text.
	 * @param string $bucket  Section bucket.
	 * @param string $heading Heading label.
	 * @return string
	 */
	private static function format_block_text( $text, $bucket, $heading ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}

		$text  = self::break_flattened_bullets( $text );
		$lines = preg_split( "/\n/", $text );
		$out   = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( '' !== $heading && 0 === strcasecmp( $line, $heading ) ) {
				$out[] = $heading;
				continue;
			}

			if ( self::line_should_skip_sentence_split( $line, $bucket, $heading ) ) {
				$out[] = $line;
				continue;
			}

			foreach ( self::split_sentences( $line ) as $sentence ) {
				$sentence = trim( $sentence );
				if ( '' !== $sentence ) {
					$out[] = $sentence;
				}
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Keep structured resume lines intact instead of sentence-splitting them.
	 *
	 * @param string $line    Current line.
	 * @param string $bucket  Section bucket.
	 * @param string $heading Heading label.
	 * @return bool
	 */
	private static function line_should_skip_sentence_split( $line, $bucket, $heading ) {
		if ( ! preg_match( '/[.!?]/', $line ) ) {
			return true;
		}

		if ( preg_match( '/^[-•]\s+/', $line ) ) {
			return true;
		}

		if ( self::is_skills_heading( $heading ) ) {
			return true;
		}

		if ( in_array( $bucket, array( 'experience', 'education' ), true ) && ! preg_match( '/\s-\s|^- /', $line ) ) {
			return true;
		}

		if ( preg_match( '/@|linkedin\.com|github\.com|\(\d{3}\)/i', $line ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Turn flattened resume bullets into their own lines without splitting date ranges.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function break_flattened_bullets( $text ) {
		$month = '(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';
		$text  = (string) $text;
		$text  = preg_replace( '/(?<=[.!?])\s+[-•]\s+/u', "\n- ", $text );
		$text  = preg_replace( '/(?<=\d{4}|Present|Current)\s+[-•]\s+(?!' . $month . '\b|\d{4}\b|Present\b|Current\b)/iu', "\n- ", $text );

		$lines = preg_split( "/\n/", $text );
		foreach ( $lines as $index => $line ) {
			$dash_count = substr_count( $line, ' - ' ) + substr_count( $line, ' • ' );
			if ( $dash_count >= 2 || ( $dash_count >= 1 && preg_match( '/^\s*[-•]\s+/', $line ) ) ) {
				$lines[ $index ] = preg_replace( '/\s+[-•]\s+(?!' . $month . '\b|\d{4}\b|Present\b|Current\b)/iu', "\n- ", $line );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Join PDF line wraps that split a sentence across lines.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function reflow_wrapped_lines( $text ) {
		$lines = preg_split( "/\n/", (string) $text );
		$out   = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( ! empty( $out ) ) {
				$previous = $out[ count( $out ) - 1 ];
				if ( ! preg_match( '/[.!?:]$/', $previous ) && ( preg_match( '/^[a-z]/', $line ) || preg_match( '/^\([A-Za-z]/', $line ) ) && 0 !== strpos( $line, '-' ) && ! preg_match( '/@|https?:\/\/|www\.|linkedin\.com|github\.com|\(\d{3}\)/i', $line ) ) {
					$out[ count( $out ) - 1 ] = $previous . ' ' . $line;
					continue;
				}
			}

			$out[] = $line;
		}

		return implode( "\n", $out );
	}

	/**
	 * Split a line into sentences with the PHP NLP library when available.
	 *
	 * @param string $text Line text.
	 * @return array
	 */
	private static function split_sentences( $text ) {
		$protected = self::protect_abbreviations( $text );
		$protected = self::protect_emails_and_urls( $protected['text'], $protected['map'] );

		if ( self::load_sentence_library() ) {
			$splitter  = new \Vanderlee\Sentence\Sentence();
			$sentences = $splitter->split( $protected['text'], \Vanderlee\Sentence\Sentence::SPLIT_TRIM );
		} else {
			$sentences = preg_split( '/(?<=[.!?])\s+/', $protected['text'] );
		}

		if ( empty( $sentences ) ) {
			$sentences = array( $protected['text'] );
		}

		foreach ( $sentences as $index => $sentence ) {
			$sentences[ $index ] = self::restore_abbreviations( $sentence, $protected['map'] );
		}

		return $sentences;
	}

	/**
	 * Protect emails and URLs so periods in domains are not treated as sentence ends.
	 *
	 * @param string $text Line text.
	 * @param array  $map  Existing token map.
	 * @return array
	 */
	private static function protect_emails_and_urls( $text, $map ) {
		$index = count( $map );

		$text = preg_replace_callback(
			'/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i',
			function ( $matches ) use ( &$map, &$index ) {
				$token         = 'ADAABBR' . $index . 'X';
				$map[ $token ] = $matches[0];
				$index++;
				return $token;
			},
			$text
		);

		$text = preg_replace_callback(
			'/\b(?:https?:\/\/|www\.)[^\s]+|\b[A-Z0-9.\-]+\.[A-Z]{2,}(?:\/[^\s]*)?/i',
			function ( $matches ) use ( &$map, &$index ) {
				$token         = 'ADAABBR' . $index . 'X';
				$map[ $token ] = $matches[0];
				$index++;
				return $token;
			},
			$text
		);

		return array(
			'text' => $text,
			'map'  => $map,
		);
	}

	/**
	 * Protect abbreviations so sentence splitting does not break A.A. or B.A.
	 *
	 * @param string $text Line text.
	 * @return array
	 */
	private static function protect_abbreviations( $text ) {
		$abbreviations = array(
			'A.A.',
			'B.A.',
			'B.S.',
			'M.A.',
			'M.S.',
			'Ph.D.',
			'U.S.',
			'I.T.',
			'Mr.',
			'Ms.',
			'Mrs.',
			'Dr.',
			'Jr.',
			'Sr.',
			'Inc.',
			'Ltd.',
			'Jan.',
			'Feb.',
			'Mar.',
			'Apr.',
			'Jun.',
			'Jul.',
			'Aug.',
			'Sep.',
			'Sept.',
			'Oct.',
			'Nov.',
			'Dec.',
		);

		$map = array();
		foreach ( $abbreviations as $index => $abbreviation ) {
			$token         = 'ADAABBR' . $index . 'X';
			$map[ $token ] = $abbreviation;
			$text          = str_replace( $abbreviation, $token, $text );
		}

		$text = preg_replace_callback(
			'/\b([A-Z])\.(?=\s+[A-Z])/',
			function ( $matches ) use ( &$map ) {
				$token         = 'ADAABBR' . count( $map ) . 'X';
				$map[ $token ] = $matches[0];
				return $token;
			},
			$text
		);

		return array(
			'text' => $text,
			'map'  => $map,
		);
	}

	/**
	 * Restore protected abbreviations after sentence splitting.
	 *
	 * @param string $text Sentence text.
	 * @param array  $map  Token map.
	 * @return string
	 */
	private static function restore_abbreviations( $text, $map ) {
		uksort(
			$map,
			function ( $left, $right ) {
				return strlen( $right ) - strlen( $left );
			}
		);

		return str_replace( array_keys( $map ), array_values( $map ), $text );
	}

	/**
	 * Load the Composer NLP sentence library.
	 *
	 * @return bool
	 */
	private static function load_sentence_library() {
		if ( class_exists( '\\Vanderlee\\Sentence\\Sentence' ) ) {
			return true;
		}

		$autoloader_path = dirname( dirname( dirname( __FILE__ ) ) ) . '/vendor/autoload.php';
		if ( file_exists( $autoloader_path ) ) {
			require_once $autoloader_path;
		}

		return class_exists( '\\Vanderlee\\Sentence\\Sentence' );
	}
}
