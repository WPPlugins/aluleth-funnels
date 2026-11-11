<?php
/**
 * A template page as plain HTML: the preview in the template library (the
 * imported pages are made of each builder's own elements instead).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Render_Html.
 */
final class Render_Html {

	/**
	 * Look being drawn.
	 *
	 * @var array
	 */
	private static $look = array();

	/**
	 * A page.
	 *
	 * @param array[] $tree Sections (Design::tree).
	 * @param array   $look Look.
	 * @return string HTML.
	 */
	public static function page( array $tree, array $look ) {
		self::$look = $look;
		$head       = Look::stack( $look['head'] );
		$body       = Look::stack( $look['body'] );
		$style      = '--h:' . ( '' !== $head ? $head : 'system-ui, sans-serif' ) . ';--b:' . ( '' !== $body ? $body : 'system-ui, sans-serif' ) . ';background:' . $look['colors']['bg'] . ';color:' . $look['colors']['ink'];
		$html       = '<div class="ax-page" style="' . esc_attr( $style ) . '">';
		foreach ( $tree as $node ) {
			$html .= self::node( $node );
		}
		return $html . '</div>';
	}

	/**
	 * Base styles of the preview.
	 *
	 * @return string CSS.
	 */
	public static function css() {
		return 'body{margin:0}.ax-page{font-family:var(--b);font-size:16px;line-height:1.6;-webkit-font-smoothing:antialiased}'
			. '.ax-page *{box-sizing:border-box}.ax-in{margin:0 auto;display:flex;flex-direction:column;width:100%}'
			. '.ax-row{display:flex;width:100%;margin:0 auto}.ax-col{display:flex;flex-direction:column;min-width:0}'
			. '.ax-h{font-family:var(--h);margin:0}.ax-p{margin:0}.ax-btn{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-weight:800;min-height:48px;padding:0 24px}'
			. '.ax-btn--lg{min-height:56px;padding:0 30px;font-size:17px}.ax-badge{display:inline-block;font-size:13px;font-weight:800;padding:6px 12px;border-radius:999px;line-height:1.3}'
			. '.ax-media{display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;width:100%}'
			. '.ax-list{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:10px}.ax-list li{display:flex;gap:10px;align-items:flex-start}'
			. '.ax-tick{flex:none;width:22px;height:22px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;margin-top:2px}'
			. '.ax-faq details{border-bottom:1px solid var(--line);padding:16px 0}.ax-faq summary{font-weight:700;cursor:pointer;font-size:17px}.ax-faq p{margin:10px 0 0}'
			. '.ax-part{border-radius:var(--r);padding:18px;display:flex;flex-direction:column;gap:10px;font-size:14px}.ax-field{height:46px;border-radius:10px;border:1px solid var(--line);display:flex;align-items:center;padding:0 12px;background:#fff;color:#4A5260}'
			. '.ax-fake-btn{height:50px;border-radius:var(--btn);display:flex;align-items:center;justify-content:center;font-weight:800}'
			. '@media (max-width:781px){.ax-row{flex-direction:column}.ax-row--keep{flex-direction:row}.ax-row--grid{flex-wrap:wrap}.ax-row--grid>.ax-col{flex:1 1 40%!important}.ax-col{flex-basis:auto!important;width:100%}.ax-row--keep>.ax-col{width:auto}}';
	}

	/**
	 * Size as CSS (fluid between phone and desktop).
	 *
	 * @param int[] $size Desktop, phone.
	 * @return string
	 */
	public static function fluid( array $size ) {
		$d = (int) $size[0];
		$m = (int) ( isset( $size[1] ) ? $size[1] : $size[0] );
		if ( $d === $m ) {
			return $d . 'px';
		}
		// From 390 px wide (phone size) to 1280 px wide (desktop size).
		$slope = ( $d - $m ) / ( 1280 - 390 );
		$base  = $m - $slope * 390;
		return 'clamp(' . $m . 'px, ' . round( $base, 2 ) . 'px + ' . round( $slope * 100, 3 ) . 'vw, ' . $d . 'px)';
	}

	/**
	 * One node.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function node( array $n ) {
		$method = 'n_' . ( isset( $n['t'] ) ? $n['t'] : '' );
		return method_exists( __CLASS__, $method ) ? self::$method( $n ) : '';
	}

	/**
	 * Children.
	 *
	 * @param array $kids Nodes.
	 * @return string
	 */
	private static function kids( array $kids ) {
		$html = '';
		foreach ( $kids as $kid ) {
			$html .= is_array( $kid ) ? self::node( $kid ) : '';
		}
		return $html;
	}

	/**
	 * Flex alignment.
	 *
	 * @param string $align left, center, right.
	 * @return string
	 */
	private static function items( $align ) {
		return 'center' === $align ? 'center' : ( 'right' === $align ? 'flex-end' : 'stretch' );
	}

	/**
	 * Section.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_section( array $n ) {
		$style = 'background:' . $n['bg'] . ';color:' . $n['color'] . ';padding:' . self::fluid( $n['pad'] ) . ' 16px;--line:' . self::$look['colors']['line'] . ';--r:' . self::$look['radius'] . 'px;--btn:' . self::$look['button'] . 'px';
		if ( ! empty( $n['border'] ) ) {
			$style .= ';border-' . ( isset( $n['edge'] ) && 'top' === $n['edge'] ? 'top' : 'bottom' ) . ':1px solid ' . $n['border'];
		}
		$inner = 'max-width:' . (int) $n['width'] . 'px;gap:' . (int) $n['gap'] . 'px;align-items:' . self::items( $n['align'] ) . ';text-align:' . ( 'center' === $n['align'] ? 'center' : 'left' );
		return '<section class="ax-sec ax-sec--' . esc_attr( isset( $n['kind'] ) ? $n['kind'] : '' ) . '" style="' . esc_attr( $style ) . '"><div class="ax-in" style="' . esc_attr( $inner ) . '">' . self::kids( $n['kids'] ) . '</div></section>';
	}

	/**
	 * Row.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_row( array $n ) {
		$valign = array(
			'center'  => 'center',
			'top'     => 'flex-start',
			'stretch' => 'stretch',
		);
		$style  = 'gap:' . (int) $n['gap'] . 'px;align-items:' . ( isset( $valign[ $n['valign'] ] ) ? $valign[ $n['valign'] ] : 'center' ) . ( ! empty( $n['max'] ) ? ';max-width:' . (int) $n['max'] . 'px' : '' );
		$mobile = isset( $n['mobile'] ) ? $n['mobile'] : 'stack';
		$html   = '<div class="ax-row' . ( 'row' === $mobile ? ' ax-row--keep' : ( 'grid' === $mobile ? ' ax-row--grid' : '' ) ) . '" style="' . esc_attr( $style ) . '">';
		foreach ( $n['cols'] as $col ) {
			$cs    = 'flex:' . ( 100 === (int) $col['w'] ? '1 1 100%' : '0 1 ' . (int) $col['w'] . '%' ) . ';gap:' . (int) $col['gap'] . 'px;align-items:' . self::items( $col['align'] ) . ';text-align:' . ( 'center' === $col['align'] ? 'center' : ( 'right' === $col['align'] ? 'right' : 'left' ) );
			$html .= '<div class="ax-col" style="' . esc_attr( $cs ) . '">' . self::kids( $col['kids'] ) . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Card.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_box( array $n ) {
		$style = 'display:flex;flex-direction:column;height:100%;gap:' . (int) $n['gap'] . 'px;padding:' . (int) $n['pad'] . 'px;border-radius:' . (int) $n['radius'] . 'px;align-items:' . self::items( $n['align'] ) . ';text-align:' . ( 'center' === $n['align'] ? 'center' : 'left' );
		if ( '' !== $n['bg'] ) {
			$style .= ';background:' . $n['bg'];
		}
		if ( '' !== $n['border'] ) {
			$style .= ';border:1px solid ' . $n['border'];
		}
		if ( $n['shadow'] ) {
			$style .= ';box-shadow:0 18px 40px rgba(14,17,22,.14)';
		}
		return '<div class="ax-box" style="' . esc_attr( $style ) . '">' . self::kids( $n['kids'] ) . '</div>';
	}

	/**
	 * Heading.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_heading( array $n ) {
		$tag   = 'h' . max( 1, min( 4, (int) $n['level'] ) );
		$style = 'font-size:' . self::fluid( $n['size'] ) . ';font-weight:' . (int) $n['weight'] . ';line-height:' . $n['lh'] . ';color:' . $n['color'] . ';text-align:' . $n['align'] . ( $n['tracking'] ? ';letter-spacing:' . $n['tracking'] . 'em' : '' );
		return '<' . $tag . ' class="ax-h" style="' . esc_attr( $style ) . '">' . esc_html( $n['text'] ) . '</' . $tag . '>';
	}

	/**
	 * Text.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_text( array $n ) {
		$style = 'font-size:' . self::fluid( $n['size'] ) . ';color:' . $n['color'] . ';text-align:' . $n['align'] . ';line-height:' . $n['lh'] . ( 400 !== (int) $n['weight'] ? ';font-weight:' . (int) $n['weight'] : '' );
		return '<p class="ax-p" style="' . esc_attr( $style ) . '">' . esc_html( $n['text'] ) . '</p>';
	}

	/**
	 * Button.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_button( array $n ) {
		$style = 'background:' . $n['bg'] . ';color:' . $n['fg'] . ';border-radius:' . (int) $n['radius'] . 'px' . ( '' !== $n['border'] ? ';border:1px solid ' . $n['border'] : '' ) . ( $n['full'] ? ';width:100%' : '' );
		$wrap  = 'display:flex;justify-content:' . ( 'center' === $n['align'] ? 'center' : ( 'right' === $n['align'] ? 'flex-end' : 'flex-start' ) );
		return '<div style="' . esc_attr( $wrap ) . '"><span class="ax-btn' . ( isset( $n['size'] ) && 'lg' === $n['size'] ? ' ax-btn--lg' : '' ) . '" style="' . esc_attr( $style ) . '">' . esc_html( $n['text'] ) . '</span></div>';
	}

	/**
	 * Small label.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_badge( array $n ) {
		$wrap = 'display:flex;justify-content:' . ( 'center' === $n['align'] ? 'center' : 'flex-start' );
		return '<div style="' . esc_attr( $wrap ) . '"><span class="ax-badge" style="' . esc_attr( 'background:' . $n['bg'] . ';color:' . $n['fg'] ) . '">' . esc_html( $n['text'] ) . '</span></div>';
	}

	/**
	 * Image place.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_media( array $n ) {
		$style = 'background:' . $n['bg'] . ';color:' . $n['fg'] . ';border-radius:' . (int) $n['radius'] . 'px;height:' . self::fluid( $n['h'] );
		return '<div class="ax-media" style="' . esc_attr( $style ) . '"><span style="opacity:.75">' . esc_html( $n['label'] ) . '</span></div>';
	}

	/**
	 * List.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_list( array $n ) {
		$html = '<ul class="ax-list" style="' . esc_attr( 'color:' . $n['color'] . ';font-size:' . self::fluid( $n['size'] ) . ';text-align:left' ) . '">';
		foreach ( $n['items'] as $i => $item ) {
			$mark  = 'number' === $n['mark'] ? (string) ( $i + 1 ) : '✓';
			$html .= '<li><span class="ax-tick" aria-hidden="true" style="' . esc_attr( 'background:' . $n['tick'] . ';color:' . ( Look::contrast( $n['tick'], '#FFFFFF' ) >= 3 ? '#FFFFFF' : '#0E1116' ) ) . '">' . esc_html( $mark ) . '</span><span>' . esc_html( $item ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Questions.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_faq( array $n ) {
		$html = '<div class="ax-faq" style="' . esc_attr( 'color:' . $n['color'] . ';--line:' . $n['line'] . ';text-align:left' ) . '">';
		foreach ( $n['items'] as $i => $item ) {
			$html .= '<details' . ( 0 === $i ? ' open' : '' ) . '><summary>' . esc_html( $item[0] ) . '</summary><p style="' . esc_attr( 'color:' . $n['muted'] ) . '">' . esc_html( $item[1] ) . '</p></details>';
		}
		return $html . '</div>';
	}

	/**
	 * Our parts, drawn as an example.
	 *
	 * @param array $n Node.
	 * @return string
	 */
	private static function n_part( array $n ) {
		$c     = self::$look['colors'];
		$btn   = 'background:' . $c['accent'] . ';color:' . $c['accentInk'];
		$box   = 'background:' . $c['card'] . ';color:' . $c['ink'] . ';border:1px solid ' . $c['line'];
		$attrs = isset( $n['attrs'] ) && is_array( $n['attrs'] ) ? $n['attrs'] : array();
		$label = static function ( $key, $fallback ) use ( $attrs ) {
			return isset( $attrs[ $key ] ) && '' !== (string) $attrs[ $key ] ? (string) $attrs[ $key ] : $fallback;
		};
		switch ( $n['name'] ) {
			case 'optin':
				return '<div class="ax-part" style="padding:0;text-align:left"><span class="ax-field">' . esc_html__( 'First name', 'aluleth-funnels' ) . '</span><span class="ax-field">' . esc_html__( 'Email', 'aluleth-funnels' ) . '</span><span style="font-size:13px">☐ ' . esc_html( Blocks::default_consent() ) . '</span><span class="ax-fake-btn" style="' . esc_attr( $btn ) . '">' . esc_html( $label( 'button', __( 'Send it to me', 'aluleth-funnels' ) ) ) . '</span></div>';
			case 'checkout':
				$bump = 'border:2px dashed ' . $c['accent'] . ';background:' . $c['soft'] . ';color:' . $c['ink'];
				return '<div class="ax-part" style="' . esc_attr( $box . ';display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:18px;text-align:left' ) . '"><div style="display:flex;flex-direction:column;gap:10px"><strong>' . esc_html__( 'Contact and payment', 'aluleth-funnels' ) . '</strong><span class="ax-field">' . esc_html__( 'Email', 'aluleth-funnels' ) . '</span><span class="ax-field">' . esc_html__( 'Name', 'aluleth-funnels' ) . '</span><span class="ax-field">' . esc_html__( 'Card or PayPal', 'aluleth-funnels' ) . '</span></div><div style="display:flex;flex-direction:column;gap:10px"><strong>' . esc_html__( 'Your order', 'aluleth-funnels' ) . '</strong><span style="display:flex;justify-content:space-between"><span>' . esc_html__( '[Your product]', 'aluleth-funnels' ) . '</span><span>[your price]</span></span><span class="ax-part" style="' . esc_attr( $bump ) . '"><strong>☐ ' . esc_html__( 'Yes, add [the extra] for [your price]', 'aluleth-funnels' ) . '</strong><span>' . esc_html__( '[One line on why it helps – the order bump.]', 'aluleth-funnels' ) . '</span></span><span class="ax-fake-btn" style="' . esc_attr( $btn ) . '">' . esc_html__( 'Pay now', 'aluleth-funnels' ) . '</span></div></div>';
			case 'order':
				return '<div class="ax-part" style="text-align:left"><strong>' . esc_html__( 'Order [the number]', 'aluleth-funnels' ) . '</strong><span style="display:flex;justify-content:space-between;border-bottom:1px solid ' . esc_attr( $c['line'] ) . ';padding:6px 0"><span>' . esc_html__( '[Your product]', 'aluleth-funnels' ) . '</span><span>[your price]</span></span><span style="display:flex;justify-content:space-between;font-weight:800"><span>' . esc_html__( 'Total', 'aluleth-funnels' ) . '</span><span>[the total]</span></span></div>';
			case 'upsell':
				return '<div class="ax-part" style="padding:0;align-items:stretch;text-align:center"><strong style="font-size:22px">[your price]</strong><span class="ax-fake-btn" style="' . esc_attr( $btn ) . '">' . esc_html( $label( 'yes', __( 'Yes, add it to my order', 'aluleth-funnels' ) ) ) . '</span><span style="text-decoration:underline">' . esc_html( $label( 'no', __( 'No thanks', 'aluleth-funnels' ) ) ) . '</span></div>';
			case 'calendar':
				return '<div class="ax-part" style="' . esc_attr( $box . ';text-align:left' ) . '"><strong>' . esc_html__( '[Event name] · [date and time]', 'aluleth-funnels' ) . '</strong><span style="text-decoration:underline">' . esc_html__( 'Add to my calendar', 'aluleth-funnels' ) . '</span></div>';
		}
		return '';
	}
}
