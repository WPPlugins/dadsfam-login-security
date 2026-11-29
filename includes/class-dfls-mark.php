<?php
/**
 * The Login Security mark: a shield with a glowing keyhole mind inside it.
 *
 * One drawing, three ways: the animated colour mark on our own screens (it
 * draws itself in, scans, and its neural network "thinks" while the Brain is
 * working on an answer), a flat copy the Brain's chat builds in the browser,
 * and a one-colour silhouette for the WordPress admin menu. All of it is
 * plain SVG and CSS: no images, no outside requests.
 *
 * @package DadsFam_Login_Security
 */

defined( 'ABSPATH' ) || exit;

/**
 * Draws the mark.
 */
final class DFLS_Mark {

	/** The shield outline (viewBox 0 0 64 64). */
	const SHIELD = 'M32 4.5C39 8.2 46 10.2 53 10.8V29C53 43.2 44 53.6 32 59.5C20 53.6 11 43.2 11 29V10.8C18 10.2 25 8.2 32 4.5Z';

	/** The keyhole: a round head that runs into a flared slot, as one shape. */
	const KEYHOLE = 'M30.6 32.42A5.6 5.6 0 1 1 33.4 32.42L35.4 41.5Q32 43 28.6 41.5Z';

	/**
	 * The admin-menu icon: the shield with the keyhole and four nodes cut out,
	 * one colour so WordPress can paint it to match the admin colour scheme.
	 * Source, before base64:
	 * <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path fill="black" fill-rule="evenodd" d="[SHIELD][KEYHOLE] and four r=2.2 circles at 21,19 43,19 17,33 47,33"/></svg>
	 */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHBhdGggZmlsbD0iYmxhY2siIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTMyIDQuNUMzOSA4LjIgNDYgMTAuMiA1MyAxMC44VjI5QzUzIDQzLjIgNDQgNTMuNiAzMiA1OS41QzIwIDUzLjYgMTEgNDMuMiAxMSAyOVYxMC44QzE4IDEwLjIgMjUgOC4yIDMyIDQuNVpNMzAuNiAzMi40MkE1LjYgNS42IDAgMSAxIDMzLjQgMzIuNDJMMzUuNCA0MS41UTMyIDQzIDI4LjYgNDEuNVpNMjEgMTYuOEEyLjIgMi4yIDAgMSAwIDIxIDIxLjJBMi4yIDIuMiAwIDEgMCAyMSAxNi44Wk00MyAxNi44QTIuMiAyLjIgMCAxIDAgNDMgMjEuMkEyLjIgMi4yIDAgMSAwIDQzIDE2LjhaTTE3IDMwLjhBMi4yIDIuMiAwIDEgMCAxNyAzNS4yQTIuMiAyLjIgMCAxIDAgMTcgMzAuOFpNNDcgMzAuOEEyLjIgMi4yIDAgMSAwIDQ3IDM1LjJBMi4yIDIuMiAwIDEgMCA0NyAzMC44WiIvPjwvc3ZnPg==';

	/** The network inside the shield: nodes (x, y, r) and the links between them. */
	const NODES = array( array( 21, 19, 1.9 ), array( 43, 19, 1.9 ), array( 17, 33, 1.7 ), array( 47, 33, 1.7 ), array( 32, 12.6, 1.6 ) );

	/** Each link runs from a node to the keyhole's head or to another node. */
	const LINKS = array( 'M21 19L28.4 24.2', 'M43 19L35.6 24.2', 'M17 33L26.6 28.6', 'M47 33L37.4 28.6', 'M32 12.6V21.3', 'M21 19L32 12.6', 'M43 19L32 12.6', 'M21 19L17 33', 'M43 19L47 33' );

	/** How many marks this page has drawn (gradient ids must be unique). */
	private static $count = 0;

	/**
	 * The animated colour mark, ready to print with wp_kses( ..., DFLS_Mark::allowed() ).
	 *
	 * @param int    $size  Size in pixels.
	 * @param string $extra Extra class names (e.g. "is-thinking").
	 * @return string
	 */
	public static function svg( $size = 48, $extra = '' ) {
		$n    = ++self::$count;
		$id   = 'dflsm' . $n;
		$size = max( 12, min( 512, (int) $size ) );
		$out  = '<svg class="dfls-mark ' . esc_attr( trim( (string) $extra ) ) . '" viewBox="0 0 64 64" width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false">';
		$out .= '<defs>';
		$out .= '<linearGradient id="' . $id . 'f" x1="14" y1="6" x2="52" y2="60" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#2459b3"></stop><stop offset="0.55" stop-color="#11284d"></stop><stop offset="1" stop-color="#0a1426"></stop></linearGradient>';
		$out .= '<linearGradient id="' . $id . 'r" x1="10" y1="8" x2="56" y2="58" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#d4ecff"></stop><stop offset="0.4" stop-color="#5aa2ff"></stop><stop offset="1" stop-color="#2563eb"></stop></linearGradient>';
		$out .= '<radialGradient id="' . $id . 'k" cx="32" cy="28" r="15" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fff6d1"></stop><stop offset="0.35" stop-color="#fcd34d"></stop><stop offset="0.75" stop-color="#f59e0b"></stop><stop offset="1" stop-color="#c2650a"></stop></radialGradient>';
		$out .= '<linearGradient id="' . $id . 's" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffffff" stop-opacity="0"></stop><stop offset="0.5" stop-color="#ffffff" stop-opacity="0.5"></stop><stop offset="1" stop-color="#ffffff" stop-opacity="0"></stop></linearGradient>';
		$out .= '<clipPath id="' . $id . 'c"><path d="' . self::SHIELD . '"></path></clipPath>';
		$out .= '</defs>';
		$out .= '<path class="dfm-body" d="' . self::SHIELD . '" fill="url(#' . $id . 'f)"></path>';
		$out .= '<g clip-path="url(#' . $id . 'c)"><g class="dfm-sweep"><rect x="-26" y="-8" width="20" height="84" fill="url(#' . $id . 's)" transform="rotate(18 32 32)"></rect></g></g>';
		$out .= '<g class="dfm-links" fill="none" stroke="#8ec8ff" stroke-width="1.1" stroke-linecap="round">';
		foreach ( self::LINKS as $d ) {
			$out .= '<path class="dfm-link" d="' . $d . '"></path>';
		}
		$out .= '</g><g class="dfm-nodes" fill="#cfe7ff">';
		foreach ( self::NODES as $i => $node ) {
			$out .= '<circle class="dfm-node dfm-n' . ( $i + 1 ) . '" cx="' . $node[0] . '" cy="' . $node[1] . '" r="' . $node[2] . '"></circle>';
		}
		$out .= '</g>';
		$out .= '<circle class="dfm-halo" cx="32" cy="27" r="7.4" fill="none" stroke="#fbbf24" stroke-width="1"></circle>';
		$out .= '<path class="dfm-key" d="' . self::KEYHOLE . '" fill="url(#' . $id . 'k)"></path>';
		$out .= '<circle class="dfm-core" cx="32" cy="27" r="2.3" fill="#fffbeb"></circle>';
		$out .= '<path class="dfm-rim" d="' . self::SHIELD . '" fill="none" stroke="url(#' . $id . 'r)" stroke-width="2.4" stroke-linejoin="round" pathLength="100"></path>';
		$out .= '</svg>';
		return $out;
	}

	/**
	 * Print the mark.
	 *
	 * @param int    $size  Size in pixels.
	 * @param string $extra Extra class names.
	 */
	public static function render( $size = 48, $extra = '' ) {
		echo wp_kses( self::svg( $size, $extra ), self::allowed() );
	}

	/**
	 * Exactly the SVG elements and attributes the mark uses, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed() {
		$shape = array(
			'class'           => true,
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'pathlength'      => true,
			'transform'       => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'x'               => true,
			'y'               => true,
			'width'           => true,
			'height'          => true,
		);
		$grad  = array(
			'id'            => true,
			'x1'            => true,
			'y1'            => true,
			'x2'            => true,
			'y2'            => true,
			'cx'            => true,
			'cy'            => true,
			'r'             => true,
			'gradientunits' => true,
		);
		return array(
			'svg'            => array(
				'class'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'defs'           => array(),
			'lineargradient' => $grad,
			'radialgradient' => $grad,
			'stop'           => array(
				'offset'       => true,
				'stop-color'   => true,
				'stop-opacity' => true,
			),
			'clippath'       => array( 'id' => true ),
			'g'              => array(
				'class'          => true,
				'clip-path'      => true,
				'fill'           => true,
				'stroke'         => true,
				'stroke-width'   => true,
				'stroke-linecap' => true,
			),
			'path'           => $shape,
			'circle'         => $shape,
			'rect'           => $shape,
		);
	}
}
