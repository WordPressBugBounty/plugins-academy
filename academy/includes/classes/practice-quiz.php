<?php
namespace Academy\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Practice questions placed inside a lesson (no grade, no attempts table).
 *
 * Questions live in the lesson meta `practice_questions`. The authoring screen
 * gets the full questions (answers included). The learn page only ever gets
 * the answer-free copy from public_view(); a student's answer is checked on
 * the server by check(), which also returns the explanation and the correct
 * answer once an answer is submitted. Nothing here is written to quiz
 * attempts or the gradebook.
 */
class PracticeQuiz {

	const TYPES = [ 'single', 'multiple', 'true_false', 'ordering', 'matching', 'fill_blanks' ];

	const MAX_QUESTIONS = 50;

	const MAX_ITEMS = 20;

	/**
	 * Cleans questions coming from the authoring screen or the database.
	 *
	 * @param mixed $value JSON string or array of questions.
	 * @return array
	 */
	public static function sanitize( $value ): array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		if ( ! is_array( $value ) ) {
			return [];
		}

		$questions = [];
		$seen      = [];
		foreach ( array_slice( array_values( $value ), 0, self::MAX_QUESTIONS ) as $raw ) {
			if ( ! is_array( $raw ) || ! in_array( $raw['type'] ?? '', self::TYPES, true ) ) {
				continue;
			}
			$id = sanitize_key( $raw['id'] ?? '' );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'q' . strtolower( wp_generate_password( 6, false, false ) );
			}
			$seen[ $id ] = true;

			$question = [
				'id'                => $id,
				'type'              => $raw['type'],
				'title'             => wp_kses_post( (string) ( $raw['title'] ?? '' ) ),
				'explanation'       => wp_kses_post( (string) ( $raw['explanation'] ?? '' ) ),
				'correct_feedback'  => self::plain_text( $raw['correct_feedback'] ?? '' ),
				'incorrect_feedback' => self::plain_text( $raw['incorrect_feedback'] ?? '' ),
			];

			switch ( $raw['type'] ) {
				case 'single':
				case 'multiple':
					$question['options'] = self::sanitize_options( $raw['options'] ?? [], 'single' === $raw['type'] );
					break;
				case 'true_false':
					$question['answer'] = filter_var( $raw['answer'] ?? true, FILTER_VALIDATE_BOOLEAN );
					break;
				case 'ordering':
					// Stored in the correct order.
					$question['items'] = self::sanitize_items( $raw['items'] ?? [] );
					break;
				case 'matching':
					$question['pairs'] = self::sanitize_pairs( $raw['pairs'] ?? [] );
					break;
				case 'fill_blanks':
					$question['text']   = self::plain_text( $raw['text'] ?? '' );
					$question['blanks'] = self::sanitize_blanks( $raw['blanks'] ?? [], $question['text'] );
					break;
			}
			$questions[] = $question;
		}//end foreach

		return $questions;
	}

	/**
	 * One line of plain text, kept exactly as typed ("<p>", "a < b"). It is only
	 * ever printed as text, never as HTML, so nothing is stripped or encoded.
	 */
	private static function plain_text( $value ): string {
		$value = wp_check_invalid_utf8( is_scalar( $value ) ? (string) $value : '' );
		$value = preg_replace( '/[\x00-\x1F\x7F ]+/', ' ', $value );
		return trim( (string) $value );
	}

	private static function item_id( $raw, array &$seen ): string {
		$id = sanitize_key( is_array( $raw ) ? ( $raw['id'] ?? '' ) : '' );
		if ( '' === $id || isset( $seen[ $id ] ) ) {
			$id = 'i' . strtolower( wp_generate_password( 5, false, false ) );
		}
		$seen[ $id ] = true;
		return $id;
	}

	private static function sanitize_options( $options, bool $only_one_correct ): array {
		$clean = [];
		$seen  = [];
		foreach ( array_slice( (array) $options, 0, self::MAX_ITEMS ) as $option ) {
			$text = self::plain_text( $option['text'] ?? '' );
			if ( '' === $text ) {
				continue;
			}
			$clean[] = [
				'id'      => self::item_id( $option, $seen ),
				'text'    => $text,
				'correct' => ! empty( $option['correct'] ) && filter_var( $option['correct'], FILTER_VALIDATE_BOOLEAN ),
			];
		}
		if ( $only_one_correct ) {
			$found = false;
			foreach ( $clean as $index => $option ) {
				if ( $option['correct'] && $found ) {
					$clean[ $index ]['correct'] = false;
				}
				$found = $found || $option['correct'];
			}
		}
		return $clean;
	}

	private static function sanitize_items( $items ): array {
		$clean = [];
		$seen  = [];
		foreach ( array_slice( (array) $items, 0, self::MAX_ITEMS ) as $item ) {
			$text = self::plain_text( $item['text'] ?? '' );
			if ( '' !== $text ) {
				$clean[] = [
					'id'   => self::item_id( $item, $seen ),
					'text' => $text,
				];
			}
		}
		return $clean;
	}

	private static function sanitize_pairs( $pairs ): array {
		$clean = [];
		$seen  = [];
		foreach ( array_slice( (array) $pairs, 0, self::MAX_ITEMS ) as $pair ) {
			$left  = self::plain_text( $pair['left'] ?? '' );
			$right = self::plain_text( $pair['right'] ?? '' );
			if ( '' !== $left && '' !== $right ) {
				$clean[] = [
					'id'    => self::item_id( $pair, $seen ),
					'left'  => $left,
					'right' => $right,
				];
			}
		}
		return $clean;
	}

	/**
	 * One list of accepted answers per `{blank}` in the text.
	 */
	private static function sanitize_blanks( $blanks, string $text ): array {
		$count = substr_count( $text, '{blank}' );
		$clean = [];
		$blanks = array_values( (array) $blanks );
		for ( $i = 0; $i < $count; $i++ ) {
			$accepted = $blanks[ $i ]['answers'] ?? [];
			if ( is_string( $accepted ) ) {
				$accepted = explode( '|', $accepted );
			}
			$accepted = array_values(
				array_filter(
					array_map( [ self::class, 'plain_text' ], (array) $accepted ),
					'strlen'
				)
			);
			$clean[] = [ 'answers' => $accepted ];
		}
		return $clean;
	}

	/**
	 * Questions as a student may see them: no correct flags, no accepted answers,
	 * no explanation. Ordering items and matching answers are shuffled.
	 */
	public static function public_view( $questions ): array {
		$public = [];
		foreach ( self::sanitize( $questions ) as $question ) {
			$view = [
				'id'    => $question['id'],
				'type'  => $question['type'],
				'title' => $question['title'],
			];
			switch ( $question['type'] ) {
				case 'single':
				case 'multiple':
					$view['options'] = array_map(
						static function ( $option ) {
							return [
								'id'   => $option['id'],
								'text' => $option['text'],
							];
						},
						$question['options']
					);
					shuffle( $view['options'] );
					break;
				case 'ordering':
					$view['items'] = $question['items'];
					shuffle( $view['items'] );
					// Never hand out the answer by chance.
					if ( count( $view['items'] ) > 1 && wp_list_pluck( $view['items'], 'id' ) === wp_list_pluck( $question['items'], 'id' ) ) {
						$view['items'] = array_reverse( $view['items'] );
					}
					break;
				case 'matching':
					$view['left']  = array_map(
						static function ( $pair ) {
							return [
								'id'   => $pair['id'],
								'text' => $pair['left'],
							];
						},
						$question['pairs']
					);
					$view['right'] = array_map(
						static function ( $pair ) use ( $question ) {
							return [
								'id'   => self::match_key( $question['id'], $pair['id'] ),
								'text' => $pair['right'],
							];
						},
						$question['pairs']
					);
					shuffle( $view['right'] );
					break;
				case 'fill_blanks':
					$view['text'] = $question['text'];
					break;
			}//end switch
			$public[] = $view;
		}//end foreach
		return $public;
	}

	/**
	 * Finds a stored question by id.
	 */
	public static function find( $questions, string $question_id ): ?array {
		foreach ( self::sanitize( $questions ) as $question ) {
			if ( $question['id'] === $question_id ) {
				return $question;
			}
		}
		return null;
	}

	/**
	 * Id of a matching pair's right-hand side as the student sees it. It is
	 * keyed with the site's salt, so it cannot be tied back to the left side.
	 */
	private static function match_key( string $question_id, string $pair_id ): string {
		return 'm' . substr( wp_hash( "practice-match|{$question_id}|{$pair_id}" ), 0, 12 );
	}

	private static function same_text( string $given, string $accepted ): bool {
		return 0 === strcasecmp( self::plain_text( $given ), self::plain_text( $accepted ) );
	}

	/**
	 * Checks one submitted answer.
	 *
	 * @param array $question A question from find().
	 * @param mixed $answer   The student's answer (shape depends on the type).
	 * @return array{correct: bool, correct_answer: mixed, results: array, explanation: string, feedback: string}
	 */
	public static function check( array $question, $answer ): array {
		$correct        = false;
		$correct_answer = null;
		$results        = [];

		switch ( $question['type'] ) {
			case 'single':
			case 'multiple':
				$right_ids      = array_values( array_map( static fn( $o ) => $o['id'], array_filter( $question['options'], static fn( $o ) => $o['correct'] ) ) );
				$given_ids      = array_values( array_unique( array_map( 'sanitize_key', array_map( 'strval', (array) $answer ) ) ) );
				sort( $right_ids );
				sort( $given_ids );
				$correct        = ! empty( $right_ids ) && $right_ids === $given_ids;
				$correct_answer = $right_ids;
				break;

			case 'true_false':
				$given          = filter_var( $answer, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				$correct        = null !== $given && $given === (bool) $question['answer'];
				$correct_answer = (bool) $question['answer'];
				break;

			case 'ordering':
				$right_ids      = array_map( static fn( $i ) => $i['id'], $question['items'] );
				$given_ids      = array_values( array_map( 'sanitize_key', array_map( 'strval', (array) $answer ) ) );
				$correct        = $right_ids === $given_ids;
				$correct_answer = $right_ids;
				$results        = array_map(
					static fn( $id, $index ) => ( $given_ids[ $index ] ?? null ) === $id,
					$right_ids,
					array_keys( $right_ids )
				);
				break;

			case 'matching':
				$given          = is_array( $answer ) ? $answer : [];
				$correct        = ! empty( $question['pairs'] );
				$correct_answer = [];
				foreach ( $question['pairs'] as $pair ) {
					$right                         = self::match_key( $question['id'], $pair['id'] );
					$correct_answer[ $pair['id'] ] = $right;
					$ok                            = isset( $given[ $pair['id'] ] ) && sanitize_key( (string) $given[ $pair['id'] ] ) === $right;
					$results[ $pair['id'] ]        = $ok;
					$correct                       = $correct && $ok;
				}
				break;

			case 'fill_blanks':
				$given          = array_values( (array) $answer );
				$correct        = ! empty( $question['blanks'] );
				$correct_answer = [];
				foreach ( $question['blanks'] as $index => $blank ) {
					$correct_answer[] = $blank['answers'][0] ?? '';
					$ok               = false;
					foreach ( $blank['answers'] as $accepted ) {
						if ( self::same_text( (string) ( $given[ $index ] ?? '' ), $accepted ) ) {
							$ok = true;
							break;
						}
					}
					$results[] = $ok;
					$correct   = $correct && $ok;
				}
				break;
		}//end switch

		return [
			'correct'        => $correct,
			'correct_answer' => $correct_answer,
			'results'        => $results,
			'explanation'    => $question['explanation'],
			'feedback'       => $correct ? $question['correct_feedback'] : $question['incorrect_feedback'],
		];
	}
}
