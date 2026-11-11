<?php
/**
 * Small drawings of a page (its sections in its colours), for the template
 * cards, the template preview and the steps on the canvas.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Mini.
 */
final class Mini {

	/**
	 * Sections drawn for a step without a template look.
	 *
	 * @param string $type Step type.
	 * @return string[]
	 */
	public static function starter_kinds( $type ) {
		$kinds = array(
			'sales'    => array( 'hero:plain', 'features', 'faq' ),
			'optin'    => array( 'optin:plain', 'features' ),
			'checkout' => array( 'checkout' ),
			'upsell'   => array( 'upsell' ),
			'thankyou' => array( 'order:plain' ),
		);
		$type  = Funnels::kind( $type );
		return isset( $kinds[ $type ] ) ? $kinds[ $type ] : array( 'hero:plain', 'features' );
	}

	/**
	 * A page drawing.
	 *
	 * @param string[] $kinds  Section kinds (kind or kind:tone).
	 * @param array    $colors Colours by role.
	 * @param string   $extra  Extra class.
	 * @return string HTML (decorative, hidden from screen readers).
	 */
	public static function page( array $kinds, array $colors, $extra = '' ) {
		$look = array( 'colors' => Look::clean_colors( $colors ) );
		$html = '<span class="alfn-pg ' . esc_attr( $extra ) . '" aria-hidden="true" style="' . esc_attr( 'background:' . $look['colors']['bg'] ) . '">';
		foreach ( array_slice( $kinds, 0, 8 ) as $kind ) {
			$parts = explode( ':', (string) $kind );
			$html .= self::section( $parts[0], isset( $parts[1] ) ? $parts[1] : '', $look );
		}
		return $html . '</span>';
	}

	/**
	 * Bar.
	 *
	 * @param string $color Colour.
	 * @param string $w     Width.
	 * @param int    $h     Height.
	 * @param string $more  More CSS.
	 * @return string
	 */
	private static function bar( $color, $w, $h = 3, $more = '' ) {
		return '<i style="' . esc_attr( 'background:' . $color . ';width:' . $w . ';height:' . (int) $h . 'px' . ( '' !== $more ? ';' . $more : '' ) ) . '"></i>';
	}

	/**
	 * A section drawing.
	 *
	 * @param string $kind Kind.
	 * @param string $tone Tone.
	 * @param array  $look Look (colours).
	 * @return string
	 */
	private static function section( $kind, $tone, array $look ) {
		$defaults = array(
			'hero'    => 'soft',
			'quotes'  => 'soft',
			'cta'     => 'accent',
			'optin'   => 'soft',
			'order'   => 'soft',
			'confirm' => 'soft',
			'video'   => 'dark',
		);
		$t        = Design::tone( '' !== $tone ? $tone : ( isset( $defaults[ $kind ] ) ? $defaults[ $kind ] : 'plain' ), $look );
		$c        = $look['colors'];
		$card     = 'background:' . $t['card'] . ';border:1px solid ' . $t['line'];
		$in       = '';
		switch ( $kind ) {
			case 'bar':
				$in = '<b class="row sb">' . self::bar( $t['ink'], '22%' ) . self::bar( $t['mark'], '18%' ) . '</b>';
				break;
			case 'hero':
			case 'checks':
			case 'about':
				$text = '<b class="col g2 f1">' . self::bar( $t['tint'], '30%', 3, 'border-radius:9px' ) . self::bar( $t['ink'], '90%', 5 ) . self::bar( $t['ink'], '70%', 5 ) . self::bar( $t['muted'], '80%', 2 ) . self::bar( $t['btn'], '38%', 6, 'border-radius:2px;margin-top:2px' ) . '</b>';
				$pic  = '<b class="pic" style="' . esc_attr( 'background:' . $t['tint'] ) . '"></b>';
				$in   = '<b class="row g4 ' . ( 'hero' === $kind ? 'tall' : '' ) . '">' . ( 'about' === $kind ? $pic . $text : $text . $pic ) . '</b>';
				break;
			case 'features':
			case 'quotes':
			case 'gallery':
				$one = 'gallery' === $kind ? '<b class="f1 box" style="' . esc_attr( 'background:' . $t['tint'] ) . '"></b>' : '<b class="f1 box col g1" style="' . esc_attr( $card ) . '">' . self::bar( $t['btn'], '20%', 3 ) . self::bar( $t['ink'], '70%', 2 ) . self::bar( $t['muted'], '90%', 1 ) . '</b>';
				$in  = '<b class="col g2 c">' . self::bar( $t['ink'], '40%', 4 ) . '<b class="row g2 w">' . $one . $one . $one . '</b></b>';
				break;
			case 'steps':
			case 'faq':
				$row = 'faq' === $kind ? '<b class="col g1 w">' . self::bar( $t['line'], '100%', 1 ) . self::bar( $t['ink'], '50%', 2, 'margin-top:2px' ) . '</b>' : '<b class="row g2 w box" style="' . esc_attr( $card ) . '">' . self::bar( $t['btn'], '8%', 3 ) . self::bar( $t['ink'], '50%', 2 ) . '</b>';
				$in  = '<b class="col g2 c">' . self::bar( $t['ink'], '40%', 4 ) . '<b class="col g1 narrow">' . $row . $row . $row . '</b></b>';
				break;
			case 'offer':
				$dark = Design::tone( 'dark', $look );
				$a    = '<b class="f1 box col g1" style="' . esc_attr( $card ) . '">' . self::bar( $t['ink'], '50%', 2 ) . self::bar( $t['ink'], '40%', 4 ) . self::bar( $t['btn'], '100%', 4 ) . '</b>';
				$b    = '<b class="f1 box col g1" style="' . esc_attr( 'background:' . $dark['bg'] ) . '">' . self::bar( $dark['ink'], '50%', 2 ) . self::bar( $dark['ink'], '40%', 4 ) . self::bar( $dark['btn'], '100%', 4 ) . '</b>';
				$in   = '<b class="col g2 c">' . self::bar( $t['ink'], '40%', 4 ) . '<b class="row g2 w">' . $a . $b . $a . '</b></b>';
				break;
			case 'guarantee':
				$in = '<b class="col g1 c box narrow" style="' . esc_attr( 'border:1px solid ' . $t['mark'] ) . '">' . self::bar( $t['btn'], '20%', 3 ) . self::bar( $t['ink'], '60%', 4 ) . self::bar( $t['muted'], '70%', 1 ) . '</b>';
				break;
			case 'cta':
				$in = '<b class="col g2 c">' . self::bar( $t['ink'], '50%', 5 ) . self::bar( $t['muted'], '40%', 2 ) . self::bar( $t['btn'], '24%', 6, 'border-radius:3px' ) . '</b>';
				break;
			case 'optin':
				$form = '<b class="col g1 f1 box" style="' . esc_attr( 'background:' . $c['card'] . ';border:1px solid ' . $c['line'] ) . '">' . self::bar( $c['line'], '100%', 4 ) . self::bar( $c['line'], '100%', 4 ) . self::bar( $c['accent'], '100%', 5 ) . '</b>';
				$in   = '<b class="row g4 tall"><b class="col g2 f1">' . self::bar( $t['btn'], '30%', 3 ) . self::bar( $t['ink'], '90%', 5 ) . self::bar( $t['ink'], '60%', 5 ) . self::bar( $t['muted'], '80%', 2 ) . '</b>' . $form . '</b>';
				break;
			case 'checkout':
				$bump = 'border:1px dashed ' . $c['accent'] . ';background:' . $c['soft'];
				$in   = '<b class="col g2 c">' . self::bar( $t['ink'], '46%', 5 ) . '<b class="row g2 w box" style="' . esc_attr( $card ) . '"><b class="col g1 f1">' . self::bar( $t['line'], '100%', 4 ) . self::bar( $t['line'], '100%', 4 ) . self::bar( $t['line'], '100%', 4 ) . '</b><b class="col g1 f1">' . self::bar( $t['muted'], '70%', 2 ) . '<b class="box" style="' . esc_attr( $bump ) . '">' . self::bar( $t['ink'], '70%', 2 ) . '</b>' . self::bar( $c['accent'], '100%', 5 ) . '</b></b></b>';
				break;
			case 'upsell':
				$in = '<b class="row g4 tall"><b class="pic" style="' . esc_attr( 'background:' . $t['tint'] ) . '"></b><b class="col g2 f1">' . self::bar( $t['btn'], '40%', 3 ) . self::bar( $t['ink'], '90%', 5 ) . self::bar( $t['muted'], '80%', 2 ) . self::bar( $c['accent'], '70%', 6 ) . self::bar( $t['muted'], '30%', 1 ) . '</b></b>';
				break;
			case 'order':
			case 'confirm':
				$in = '<b class="col g2 c">' . self::bar( $t['ink'], '50%', 5 ) . self::bar( $t['muted'], '40%', 2 ) . '<b class="box col g1 narrow" style="' . esc_attr( 'background:' . $c['card'] . ';border:1px solid ' . $c['line'] ) . '">' . self::bar( $c['ink'], '40%', 2 ) . self::bar( $c['line'], '100%', 1 ) . self::bar( $c['ink'], '60%', 2 ) . '</b><b class="row g2 w"><b class="f1 box" style="' . esc_attr( $card ) . '"></b><b class="f1 box" style="' . esc_attr( $card ) . '"></b><b class="f1 box" style="' . esc_attr( $card ) . '"></b></b></b>';
				break;
			case 'video':
				$in = '<b class="col g2 c">' . self::bar( $t['ink'], '40%', 4 ) . '<b class="pic wide" style="' . esc_attr( 'background:' . $t['tint'] ) . '"></b></b>';
				break;
			case 'facts':
				$in = '<b class="row g4 sb">' . self::bar( $t['ink'], '14%', 5 ) . self::bar( $t['ink'], '14%', 5 ) . self::bar( $t['ink'], '14%', 5 ) . '</b>';
				break;
			case 'footer':
				$in = '<b class="row c">' . self::bar( $t['muted'], '40%', 1 ) . '</b>';
				break;
		}
		return '<b class="alfn-pg-s alfn-pg-s--' . esc_attr( $kind ) . '" style="' . esc_attr( 'background:' . $t['bg'] ) . '">' . $in . '</b>';
	}
}
