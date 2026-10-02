<?php
/**
 * Understanding by meaning.
 *
 * When the Brain's keyword rules find nothing - or only a weak, generic match - it works
 * out what a question is ABOUT from the meaning of its words, using three plain-text files
 * in the plugin's data folder: the ideas it listens for (brain-concepts.txt), example
 * questions for every topic (brain-examples.txt) and the nearest known idea for thousands of
 * other words (brain-meanings.txt, worked out from GloVe word vectors, public domain).
 * It runs here, on your site; nothing is sent anywhere. It only ever chooses what to show
 * you - anything that changes something still needs exact words and your click.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small, explainable language-understanding layer (English).
 */
final class DFLS_Meaning {

	/** Topics meaning may choose - every one of them only shows you something. */
	const TOPICS = array( 'status', 'attackers', 'lockouts', 'summary', 'people', 'online', 'count', 'rhythm', 'last', 'targeted', 'usernames', 'diary', 'brain', 'breach', 'blocked', 'whatsnew', 'trust', 'myip', 'help' );

	/** Ideas that shape a question but cannot, alone, make it one about your sign-in security. */
	const MODIFIERS = array( 'TIMEWORDS', 'HOWMANY', 'WHEN', 'LAST' );

	/** Words that open a yes/no question. */
	const YESNO = array( 'is', 'are', 'am', 'do', 'does', 'did', 'can', 'could', 'has', 'have', 'should', 'was', 'were', 'will', 'any', 'anyone', 'anybody' );

	/** Small words that carry no topic of their own. */
	const STOP = array( 'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'am', 'i', 'me', 'my', 'mine', 'you', 'your', 'we', 'our', 'us', 'it', 'its', 'this', 'that', 'these', 'those', 'to', 'of', 'in', 'on', 'at', 'for', 'from', 'by', 'with', 'and', 'or', 'but', 'do', 'does', 'did', 'have', 'has', 'had', 'can', 'could', 'will', 'would', 'should', 'shall', 'may', 'might', 'must', 'there', 'here', 'what', 'which', 'who', 'whom', 'whose', 'when', 'where', 'why', 'how', 'any', 'some', 'all', 'no', 'not', 'so', 'if', 'then', 'than', 'too', 'very', 'just', 'please', 'show', 'tell', 'give', 'let', 'get', 'got' );

	/** Gives topics a small chance on words their examples never used. */
	const SMOOTH = 0.3;

	/**
	 * What a question is about.
	 *
	 * @param string $text The question, lower case.
	 * @return array 'topics' => topic => likelihood (0-1, highest first); 'about' => true when
	 *               the question plainly concerns sign-ins or security (not just the weather).
	 */
	public static function classify( $text ) {
		$d     = self::data();
		$f     = self::features( $d, $text );
		$size  = max( 1, count( $d['feats'] ) );
		$score = array();
		foreach ( $d['cnt'] as $topic => $cnt ) {
			$s = 0.0;
			foreach ( $f['all'] as $k => $v ) {
				if ( isset( $d['feats'][ $k ] ) ) {
					$s += $v * log( ( ( isset( $cnt[ $k ] ) ? $cnt[ $k ] : 0 ) + self::SMOOTH ) / ( $d['tot'][ $topic ] + self::SMOOTH * $size ) );
				}
			}
			$score[ $topic ] = $s;
		}
		if ( ! $score ) {
			return array(
				'topics' => array(),
				'about'  => false,
			);
		}
		$top = max( $score );
		$sum = 0.0;
		foreach ( $score as $topic => $s ) {
			$score[ $topic ] = exp( $s - $top );
			$sum            += $score[ $topic ];
		}
		foreach ( $score as $topic => $s ) {
			$score[ $topic ] = $s / $sum;
		}
		arsort( $score );
		return array(
			'topics' => $score,
			'about'  => $f['about'],
		);
	}

	/**
	 * Whether the Brain knows this word (so a typo-fix should not replace it).
	 *
	 * @param string $word One word.
	 * @return bool
	 */
	public static function knows( $word ) {
		$d = self::data();
		foreach ( self::tokens( $word ) as $w ) {
			if ( isset( $d['words'][ self::stem( $w ) ] ) || isset( $d['near'][ $w ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Words in a piece of text.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function tokens( $text ) {
		$text = str_replace( array( "\u{2019}", "\u{2018}" ), "'", strtolower( (string) $text ) );
		$text = preg_replace( "/'(s|re|ve|ll|d|m|t)\\b/", ' ', $text );
		preg_match_all( '/[a-z]+/', (string) $text, $m );
		return $m[0];
	}

	/**
	 * A word's stem, so "attackers", "attacking" and "attacked" are one word.
	 *
	 * @param string $w Word.
	 * @return string
	 */
	public static function stem( $w ) {
		$n = strlen( $w );
		if ( $n <= 3 ) {
			return $w;
		}
		foreach ( array( 'ies', 'ied' ) as $suf ) {
			if ( substr( $w, -3 ) === $suf && $n - 3 >= 3 ) {
				return substr( $w, 0, -3 ) . 'y';
			}
		}
		foreach ( array( 'sses', 'shes', 'ches', 'xes', 'zes' ) as $suf ) {
			if ( substr( $w, -strlen( $suf ) ) === $suf ) {
				return substr( $w, 0, -2 );
			}
		}
		foreach ( array( 'ing', 'ers', 'ed', 'er', 'ly' ) as $suf ) {
			$l = strlen( $suf );
			if ( substr( $w, -$l ) === $suf && $n - $l >= 3 ) {
				return substr( $w, 0, -$l );
			}
		}
		if ( 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) && $n - 1 >= 3 ) {
			return substr( $w, 0, -1 );
		}
		return $w;
	}

	/**
	 * The ideas in a question: whole phrases first, then single words, then the nearest
	 * known idea for words it was never taught, plus the kind of question it is.
	 *
	 * @param array  $d    Loaded data.
	 * @param string $text Question.
	 * @return array 'all' => idea => weight; 'about' => whether a taught idea (not only a
	 *               word-meaning guess) shows the question concerns sign-in security.
	 */
	private static function features( array $d, $text ) {
		$t     = self::tokens( $text );
		$n     = count( $t );
		$f     = array();
		$exact = array();
		$used  = array_fill( 0, max( 1, $n ), false );
		for ( $i = 0; $i < $n; ) {
			$hit = 0;
			for ( $len = min( $d['maxlen'], $n - $i ); $len >= 2; $len-- ) {
				$key = implode( ' ', array_slice( $t, $i, $len ) );
				if ( isset( $d['phrases'][ $key ] ) ) {
					foreach ( array_keys( $d['phrases'][ $key ] ) as $idea ) {
						$f[ $idea ]     = 1.0;
						$exact[ $idea ] = true;
					}
					for ( $k = $i; $k < $i + $len; $k++ ) {
						$used[ $k ] = true;
					}
					$hit = $len;
					break;
				}
			}
			$i += $hit ? $hit : 1;
		}
		foreach ( $t as $k => $w ) {
			if ( $used[ $k ] ) {
				continue;
			}
			$s = self::stem( $w );
			if ( isset( $d['words'][ $s ] ) ) {
				foreach ( array_keys( $d['words'][ $s ] ) as $idea ) {
					$f[ $idea ]     = 1.0;
					$exact[ $idea ] = true;
				}
			} elseif ( isset( $d['near'][ $w ] ) && ! in_array( $w, self::STOP, true ) ) {
				foreach ( $d['near'][ $w ][0] as $idea ) {
					$f[ $idea ] = max( isset( $f[ $idea ] ) ? $f[ $idea ] : 0.0, $d['near'][ $w ][1] );
				}
			}
		}
		if ( array_intersect( $t, array( 'who', 'whom', 'whose' ) ) ) {
			$f['Q_WHO'] = 1.0;
		}
		if ( in_array( 'where', $t, true ) ) {
			$f['Q_WHERE'] = 1.0;
		}
		if ( in_array( 'which', $t, true ) ) {
			$f['Q_WHICH'] = 1.0;
		}
		if ( array_intersect( $t, array( 'you', 'your', 'yourself' ) ) ) {
			$f['Q_YOU'] = 1.0;
		}
		if ( array_intersect( $t, array( 'me', 'my', 'i', 'mine' ) ) ) {
			$f['Q_ME'] = 1.0;
		}
		if ( $t && in_array( $t[0], self::YESNO, true ) ) {
			$f['Q_YESNO'] = 1.0;
		}
		$about = (bool) array_diff( array_keys( $exact ), self::MODIFIERS );
		return array(
			'all'   => $f,
			'about' => $about,
		);
	}

	/**
	 * The thesaurus, the word-meaning table and what each topic's examples taught it.
	 *
	 * @return array
	 */
	private static function data() {
		static $d = null;
		if ( null !== $d ) {
			return $d;
		}
		$dir = DFLS_DIR . 'data/';
		$d   = array(
			'phrases' => array(),
			'words'   => array(),
			'near'    => array(),
			'maxlen'  => 1,
			'cnt'     => array(),
			'tot'     => array(),
			'feats'   => array(),
		);
		foreach ( self::lines( $dir . 'brain-concepts.txt' ) as $line ) {
			$parts = explode( ':', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$idea = trim( $parts[0] );
			foreach ( explode( ',', $parts[1] ) as $item ) {
				$t = self::tokens( $item );
				if ( 1 === count( $t ) ) {
					$d['words'][ self::stem( $t[0] ) ][ $idea ] = true;
				} elseif ( $t ) {
					$d['phrases'][ implode( ' ', $t ) ][ $idea ] = true;

					$d['maxlen'] = max( $d['maxlen'], count( $t ) );
				}
			}
		}
		foreach ( self::lines( $dir . 'brain-meanings.txt' ) as $line ) {
			$p = explode( ' ', $line );
			if ( 3 === count( $p ) ) {
				$d['near'][ $p[0] ] = array( explode( ',', $p[1] ), (float) $p[2] );
			}
		}
		foreach ( self::lines( $dir . 'brain-examples.txt' ) as $line ) {
			$parts = explode( ':', $line, 2 );
			$topic = trim( $parts[0] );
			if ( 2 !== count( $parts ) || ! in_array( $topic, self::TOPICS, true ) ) {
				continue;
			}
			$f = self::features( $d, trim( $parts[1] ) );
			if ( ! isset( $d['cnt'][ $topic ] ) ) {
				$d['cnt'][ $topic ] = array();
				$d['tot'][ $topic ] = 0.0;
			}
			foreach ( $f['all'] as $k => $v ) {
				$d['cnt'][ $topic ][ $k ] = ( isset( $d['cnt'][ $topic ][ $k ] ) ? $d['cnt'][ $topic ][ $k ] : 0.0 ) + $v;
				$d['tot'][ $topic ]      += $v;
				$d['feats'][ $k ]         = true;
			}
		}
		return $d;
	}

	/**
	 * The meaningful lines of one of the data files.
	 *
	 * @param string $path File.
	 * @return array
	 */
	private static function lines( $path ) {
		$rows = is_readable( $path ) ? file( $path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array();
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$row = trim( $row );
			if ( '' !== $row && '#' !== $row[0] ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}
