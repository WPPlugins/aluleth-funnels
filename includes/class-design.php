<?php
/**
 * Page designs of the templates, independent of any builder: each template
 * page is a list of sections (hero, benefits, curriculum, FAQ, checkout…),
 * and each section becomes a small tree of plain parts (section, row, box,
 * heading, text, button, badge, image place, list, questions, one of our
 * parts). Every builder then turns that tree into its own native elements.
 *
 * Texts in [brackets] are there to be replaced. There are no invented
 * reviews, numbers or names: places for real ones say so.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Design.
 */
final class Design {

	/**
	 * Link of the buttons that lead to the next step (set on the page when shown).
	 */
	const NEXT = '#alfn-next';

	/**
	 * Section kinds.
	 *
	 * @return string[]
	 */
	public static function kinds() {
		return array( 'bar', 'hero', 'features', 'checks', 'steps', 'about', 'quotes', 'offer', 'faq', 'guarantee', 'cta', 'optin', 'checkout', 'upsell', 'order', 'confirm', 'video', 'gallery', 'facts', 'footer' );
	}

	/**
	 * The tree of a page.
	 *
	 * @param array $sections Sections of the page (each with its 'kind').
	 * @param array $look     Look (see Look::clean) plus 'weight' and 'tracking'.
	 * @return array[] Section nodes.
	 */
	public static function tree( array $sections, array $look ) {
		$look = array_merge(
			array(
				'weight'   => 800,
				'tracking' => -0.02,
			),
			$look
		);
		$out  = array();
		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) || ! isset( $section['kind'] ) || ! in_array( $section['kind'], self::kinds(), true ) ) {
				continue;
			}
			$node = call_user_func( array( __CLASS__, 'kind_' . $section['kind'] ), $section, $look );
			if ( $node ) {
				$node['kind'] = $section['kind'];
				$out[]        = $node;
			}
		}
		return $out;
	}

	/**
	 * Colours of a section tone.
	 *
	 * @param string $tone plain, soft, dark or accent.
	 * @param array  $look Look.
	 * @return array<string, string>
	 */
	public static function tone( $tone, array $look ) {
		$c = $look['colors'];
		switch ( $tone ) {
			case 'soft':
				return array(
					'bg'    => $c['soft'],
					'ink'   => $c['ink'],
					'muted' => $c['muted'],
					'card'  => $c['card'],
					'line'  => $c['line'],
					'btn'   => $c['accent'],
					'btnFg' => $c['accentInk'],
					'tint'  => $c['tint'],
					'mark'  => $c['accent'],
				);
			case 'dark':
				$btn = Look::contrast( $c['accent'], $c['dark'] ) < 2 ? $c['darkInk'] : $c['accent'];
				return array(
					'bg'    => $c['dark'],
					'ink'   => $c['darkInk'],
					'muted' => Look::mix( $c['darkInk'], $c['dark'], 0.8 ),
					'card'  => Look::mix( $c['darkInk'], $c['dark'], 0.07 ),
					'line'  => Look::mix( $c['darkInk'], $c['dark'], 0.2 ),
					'btn'   => $btn,
					'btnFg' => $btn === $c['accent'] ? $c['accentInk'] : $c['dark'],
					'tint'  => Look::mix( $c['darkInk'], $c['dark'], 0.14 ),
					'mark'  => $btn,
				);
			case 'accent':
				// Cards and image places go darker under light text (lighter under dark text), so text stays readable.
				$shade = Look::contrast( $c['accentInk'], '#FFFFFF' ) < Look::contrast( $c['accentInk'], '#000000' ) ? '#000000' : '#FFFFFF';
				return array(
					'bg'    => $c['accent'],
					'ink'   => $c['accentInk'],
					'muted' => $c['accentInk'],
					'card'  => Look::mix( $shade, $c['accent'], 0.12 ),
					'line'  => Look::mix( $c['accentInk'], $c['accent'], 0.35 ),
					'btn'   => $c['accentInk'],
					'btnFg' => $c['accent'],
					'tint'  => Look::mix( $shade, $c['accent'], 0.2 ),
					'mark'  => $c['accentInk'],
				);
		}
		return array(
			'bg'    => $c['bg'],
			'ink'   => $c['ink'],
			'muted' => $c['muted'],
			'card'  => $c['card'],
			'line'  => $c['line'],
			'btn'   => $c['accent'],
			'btnFg' => $c['accentInk'],
			'tint'  => $c['tint'],
			'mark'  => $c['accent'],
		);
	}

	/* ---------- Parts of the tree ---------- */

	/**
	 * Section (full width band, content in the middle).
	 *
	 * @param array $t     Tone colours.
	 * @param array $kids  Children.
	 * @param array $o     width, pad [top/bottom desktop, mobile], align, gap.
	 * @return array
	 */
	private static function section( array $t, array $kids, array $o = array() ) {
		return array_merge(
			array(
				't'     => 'section',
				'bg'    => $t['bg'],
				'color' => $t['ink'],
				'width' => 1120,
				'pad'   => array( 96, 56 ),
				'align' => 'left',
				'gap'   => 20,
				'kids'  => array_values( array_filter( $kids ) ),
			),
			$o
		);
	}

	/**
	 * Row of columns (stacked on phones).
	 *
	 * @param array[] $cols  Columns: w (percent), kids.
	 * @param array   $o     gap, valign.
	 * @return array
	 */
	private static function row( array $cols, array $o = array() ) {
		return array_merge(
			array(
				't'      => 'row',
				'gap'    => 48,
				'valign' => 'center',
				'cols'   => $cols,
			),
			$o
		);
	}

	/**
	 * Column.
	 *
	 * @param int   $w    Width in percent.
	 * @param array $kids Children.
	 * @param array $o    gap, align.
	 * @return array
	 */
	private static function col( $w, array $kids, array $o = array() ) {
		return array_merge(
			array(
				'w'     => (int) $w,
				'gap'   => 16,
				'align' => 'left',
				'kids'  => array_values( array_filter( $kids ) ),
			),
			$o
		);
	}

	/**
	 * Card.
	 *
	 * @param array $t    Tone colours.
	 * @param array $look Look.
	 * @param array $kids Children.
	 * @param array $o    bg, border, pad, shadow, align, gap.
	 * @return array
	 */
	private static function box( array $t, array $look, array $kids, array $o = array() ) {
		return array_merge(
			array(
				't'      => 'box',
				'bg'     => $t['card'],
				'border' => $t['line'],
				'radius' => $look['radius'],
				'pad'    => 28,
				'shadow' => false,
				'align'  => 'left',
				'gap'    => 12,
				'kids'   => array_values( array_filter( $kids ) ),
			),
			$o
		);
	}

	/**
	 * Heading.
	 *
	 * @param string $text  Text.
	 * @param int    $level 1–4.
	 * @param array  $t     Tone colours.
	 * @param array  $look  Look.
	 * @param array  $o     size [desktop, mobile], align, color.
	 * @return array|null
	 */
	private static function h( $text, $level, array $t, array $look, array $o = array() ) {
		if ( '' === (string) $text ) {
			return null;
		}
		$sizes = array(
			1 => array( 56, 36 ),
			2 => array( 40, 28 ),
			3 => array( 21, 19 ),
			4 => array( 17, 16 ),
		);
		return array_merge(
			array(
				't'        => 'heading',
				'text'     => (string) $text,
				'level'    => (int) $level,
				'size'     => $sizes[ (int) $level ],
				'color'    => $t['ink'],
				'align'    => 'left',
				'weight'   => $level <= 2 ? (int) $look['weight'] : 700,
				'tracking' => $level <= 2 ? (float) $look['tracking'] : 0,
				'lh'       => $level <= 2 ? 1.1 : 1.3,
				'font'     => 'head',
			),
			$o
		);
	}

	/**
	 * Text.
	 *
	 * @param string $text Text.
	 * @param array  $t    Tone colours.
	 * @param array  $o    size, color, align, weight.
	 * @return array|null
	 */
	private static function p( $text, array $t, array $o = array() ) {
		if ( '' === (string) $text ) {
			return null;
		}
		return array_merge(
			array(
				't'      => 'text',
				'text'   => (string) $text,
				'size'   => array( 17, 16 ),
				'color'  => $t['muted'],
				'align'  => 'left',
				'weight' => 400,
				'lh'     => 1.6,
			),
			$o
		);
	}

	/**
	 * Button.
	 *
	 * @param string $text Label.
	 * @param array  $t    Tone colours.
	 * @param array  $look Look.
	 * @param array  $o    url, align, ghost, full.
	 * @return array|null
	 */
	private static function btn( $text, array $t, array $look, array $o = array() ) {
		if ( '' === (string) $text ) {
			return null;
		}
		$ghost = ! empty( $o['ghost'] );
		return array_merge(
			array(
				't'      => 'button',
				'text'   => (string) $text,
				'url'    => self::NEXT,
				'bg'     => $ghost ? 'transparent' : $t['btn'],
				'fg'     => $ghost ? $t['ink'] : $t['btnFg'],
				'border' => $ghost ? $t['line'] : '',
				'radius' => $look['button'],
				'align'  => 'left',
				'full'   => false,
			),
			$o
		);
	}

	/**
	 * Small label.
	 *
	 * @param string $text Text.
	 * @param array  $t    Tone colours.
	 * @param array  $o    bg, fg, align.
	 * @return array|null
	 */
	private static function badge( $text, array $t, array $o = array() ) {
		if ( '' === (string) $text ) {
			return null;
		}
		return array_merge(
			array(
				't'     => 'badge',
				'text'  => (string) $text,
				'bg'    => $t['tint'],
				'fg'    => $t['ink'],
				'align' => 'left',
			),
			$o
		);
	}

	/**
	 * Place for an image or a video (a coloured box to replace).
	 *
	 * @param string $label Label.
	 * @param array  $t     Tone colours.
	 * @param array  $look  Look.
	 * @param array  $o     h [desktop, mobile], bg, fg.
	 * @return array
	 */
	private static function media( $label, array $t, array $look, array $o = array() ) {
		return array_merge(
			array(
				't'      => 'media',
				'label'  => (string) $label,
				'h'      => array( 380, 240 ),
				'bg'     => $t['tint'],
				'fg'     => $t['ink'],
				'radius' => $look['radius'],
			),
			$o
		);
	}

	/**
	 * List.
	 *
	 * @param string[] $items Items.
	 * @param array    $t     Tone colours.
	 * @param array    $o     mark (check, number, dot), color.
	 * @return array|null
	 */
	private static function items( array $items, array $t, array $o = array() ) {
		$items = array_values( array_filter( array_map( 'strval', $items ), 'strlen' ) );
		if ( ! $items ) {
			return null;
		}
		return array_merge(
			array(
				't'     => 'list',
				'items' => $items,
				'mark'  => 'check',
				'color' => $t['ink'],
				'tick'  => $t['mark'],
				'size'  => array( 17, 16 ),
			),
			$o
		);
	}

	/**
	 * One of our parts (form, checkout, order details, offer box, calendar link).
	 *
	 * @param string $name  optin, checkout, order, upsell, calendar.
	 * @param array  $attrs Attributes.
	 * @return array
	 */
	private static function part( $name, array $attrs = array() ) {
		return array(
			't'     => 'part',
			'name'  => (string) $name,
			'attrs' => $attrs,
		);
	}

	/**
	 * Text field of a section.
	 *
	 * @param array  $s   Section.
	 * @param string $key Key.
	 * @return string
	 */
	private static function s( array $s, $key ) {
		return isset( $s[ $key ] ) && is_scalar( $s[ $key ] ) ? (string) $s[ $key ] : '';
	}

	/**
	 * List field of a section.
	 *
	 * @param array  $s   Section.
	 * @param string $key Key.
	 * @return array
	 */
	private static function a( array $s, $key ) {
		return isset( $s[ $key ] ) && is_array( $s[ $key ] ) ? array_values( $s[ $key ] ) : array();
	}

	/**
	 * Link of a section's button: the next step, or the address given.
	 *
	 * @param array $s Section.
	 * @return string
	 */
	private static function url( array $s ) {
		$url = self::s( $s, 'url' );
		return '' !== $url ? $url : self::NEXT;
	}

	/**
	 * Tone of a section.
	 *
	 * @param array  $s       Section.
	 * @param array  $look    Look.
	 * @param string $fallback Tone when the section has none.
	 * @return array
	 */
	private static function t( array $s, array $look, $fallback = 'plain' ) {
		$tone = self::s( $s, 'tone' );
		return self::tone( in_array( $tone, array( 'plain', 'soft', 'dark', 'accent' ), true ) ? $tone : $fallback, $look );
	}

	/* ---------- Section kinds ---------- */

	/**
	 * Top bar: brand and a short note.
	 *
	 * @param array $s    brand, note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_bar( array $s, array $look ) {
		$t = self::t( $s, $look );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col(
							50,
							array(
								self::p(
									self::s( $s, 'brand' ),
									$t,
									array(
										'color'  => $t['ink'],
										'weight' => 800,
										'size'   => array( 17, 16 ),
									)
								),
							)
						),
						self::col(
							50,
							array(
								self::p(
									self::s( $s, 'note' ),
									$t,
									array(
										'color'  => $t['mark'],
										'weight' => 700,
										'size'   => array( 15, 14 ),
										'align'  => 'right',
									)
								),
							),
							array( 'align' => 'right' )
						),
					),
					array(
						'gap'    => 16,
						'mobile' => 'row',
					)
				),
			),
			array(
				'pad'    => array( 18, 14 ),
				'border' => $t['line'],
				'edge'   => 'bottom',
			)
		);
	}

	/**
	 * Hero: badge, title, text, button and an image place (split, centred or tall).
	 *
	 * @param array $s    variant (split, center), badge, title, text, cta, note, media, points, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_hero( array $s, array $look ) {
		$t      = self::t( $s, $look, 'soft' );
		$center = 'center' === self::s( $s, 'variant' );
		$align  = $center ? 'center' : 'left';
		$text   = array(
			self::badge( self::s( $s, 'badge' ), $t, array( 'align' => $align ) ),
			self::h( self::s( $s, 'title' ), 1, $t, $look, array( 'align' => $align ) ),
			self::p(
				self::s( $s, 'text' ),
				$t,
				array(
					'size'  => array( 20, 17 ),
					'align' => $align,
				)
			),
			self::items( self::a( $s, 'points' ), $t ),
			self::btn(
				self::s( $s, 'cta' ),
				$t,
				$look,
				array(
					'url'   => self::url( $s ),
					'align' => $align,
					'size'  => 'lg',
				)
			),
			self::p(
				self::s( $s, 'note' ),
				$t,
				array(
					'size'  => array( 14, 14 ),
					'align' => $align,
				)
			),
		);
		$media  = self::s( $s, 'media' );
		if ( $center ) {
			$kids = array(
				self::col(
					100,
					$text,
					array(
						'align' => 'center',
						'gap'   => 18,
					)
				),
			);
			$out  = array( self::row( $kids, array( 'max' => 820 ) ) );
			if ( '' !== $media ) {
				$out[] = self::media( $media, $t, $look, array( 'h' => array( 460, 220 ) ) );
			}
			return self::section(
				$t,
				$out,
				array(
					'pad'   => array( 112, 64 ),
					'align' => 'center',
					'gap'   => 48,
				)
			);
		}
		if ( '' === $media ) {
			return self::section( $t, array( self::row( array( self::col( 100, $text, array( 'gap' => 18 ) ) ), array( 'max' => 820 ) ) ), array( 'pad' => array( 112, 64 ) ) );
		}
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col( 54, $text, array( 'gap' => 18 ) ),
						self::col( 46, array( self::media( $media, $t, $look, array( 'h' => array( 440, 240 ) ) ) ) ),
					),
					array( 'gap' => 56 )
				),
			),
			array( 'pad' => array( 104, 56 ) )
		);
	}

	/**
	 * Title block of a section (badge, title, text), left or centred.
	 *
	 * @param array  $s     Section.
	 * @param array  $t     Tone colours.
	 * @param array  $look  Look.
	 * @param string $align left or center.
	 * @return array|null Row or null.
	 */
	private static function intro( array $s, array $t, array $look, $align = 'center' ) {
		$kids = array_filter(
			array(
				self::badge( self::s( $s, 'badge' ), $t, array( 'align' => $align ) ),
				self::h( self::s( $s, 'title' ), 2, $t, $look, array( 'align' => $align ) ),
				self::p(
					self::s( $s, 'text' ),
					$t,
					array(
						'align' => $align,
						'size'  => array( 18, 16 ),
					)
				),
			)
		);
		if ( ! $kids ) {
			return null;
		}
		return self::row(
			array(
				self::col(
					100,
					array_values( $kids ),
					array(
						'align' => $align,
						'gap'   => 14,
					)
				),
			),
			array( 'max' => 760 )
		);
	}

	/**
	 * Benefits or features in cards.
	 *
	 * @param array $s    title, text, items [[title, text]], style (cards, numbers, plain), tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_features( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$style = self::s( $s, 'style' );
		$items = array_slice( self::a( $s, 'items' ), 0, 6 );
		$per   = count( $items ) % 3 === 0 || count( $items ) > 4 ? 3 : ( 4 === count( $items ) ? 2 : max( 1, count( $items ) ) );
		$cols  = array();
		foreach ( $items as $i => $item ) {
			$item   = array_values( (array) $item );
			$kids   = array(
				'numbers' === $style ? self::badge(
					(string) ( $i + 1 ),
					$t,
					array(
						'bg' => $t['btn'],
						'fg' => $t['btnFg'],
					)
				) : null,
				self::h( isset( $item[0] ) ? (string) $item[0] : '', 3, $t, $look ),
				self::p( isset( $item[1] ) ? (string) $item[1] : '', $t, array( 'size' => array( 16, 15 ) ) ),
			);
			$cols[] = self::col(
				(int) floor( 100 / $per ),
				array(
					'plain' === $style ? self::box(
						$t,
						$look,
						$kids,
						array(
							'pad'    => 0,
							'border' => '',
							'bg'     => '',
						)
					) : self::box(
						$t,
						$look,
						$kids
					),
				)
			);
		}
		$rows = array();
		foreach ( array_chunk( $cols, $per ) as $chunk ) {
			$rows[] = self::row(
				$chunk,
				array(
					'gap'    => 20,
					'valign' => 'stretch',
				)
			);
		}
		return self::section( $t, array_merge( array( self::intro( $s, $t, $look ) ), $rows ), array( 'gap' => 40 ) );
	}

	/**
	 * A checklist next to an image place (or alone).
	 *
	 * @param array $s    badge, title, text, items, media, side (left, right), cta, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_checks( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$text  = array(
			self::badge( self::s( $s, 'badge' ), $t ),
			self::h( self::s( $s, 'title' ), 2, $t, $look ),
			self::p( self::s( $s, 'text' ), $t ),
			self::items( self::a( $s, 'items' ), $t ),
			self::btn( self::s( $s, 'cta' ), $t, $look, array( 'url' => self::url( $s ) ) ),
		);
		$media = self::s( $s, 'media' );
		if ( '' === $media ) {
			return self::section( $t, array( self::row( array( self::col( 100, $text, array( 'gap' => 18 ) ) ), array( 'max' => 760 ) ) ) );
		}
		$cols = array(
			self::col( 50, $text, array( 'gap' => 18 ) ),
			self::col( 50, array( self::media( $media, $t, $look, array( 'h' => array( 420, 240 ) ) ) ) ),
		);
		if ( 'left' === self::s( $s, 'side' ) ) {
			$cols = array_reverse( $cols );
		}
		return self::section( $t, array( self::row( $cols, array( 'gap' => 56 ) ) ) );
	}

	/**
	 * Numbered steps: a curriculum, a programme, how it works.
	 *
	 * @param array $s    badge, title, text, items [[title, text]], tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_steps( array $s, array $look ) {
		$t    = self::t( $s, $look );
		$rows = array();
		foreach ( array_slice( self::a( $s, 'items' ), 0, 10 ) as $i => $item ) {
			$item   = array_values( (array) $item );
			$rows[] = self::box(
				$t,
				$look,
				array(
					self::row(
						array(
							self::col(
								12,
								array(
									self::badge(
										sprintf( '%02d', $i + 1 ),
										$t,
										array(
											'bg' => $t['btn'],
											'fg' => $t['btnFg'],
										)
									),
								)
							),
							self::col(
								88,
								array(
									self::h( isset( $item[0] ) ? (string) $item[0] : '', 3, $t, $look ),
									self::p( isset( $item[1] ) ? (string) $item[1] : '', $t, array( 'size' => array( 16, 15 ) ) ),
								),
								array( 'gap' => 6 )
							),
						),
						array(
							'gap'    => 16,
							'valign' => 'top',
							'mobile' => 'row',
						)
					),
				),
				array( 'pad' => 22 )
			);
		}
		return self::section(
			$t,
			array(
				self::intro( $s, $t, $look ),
				self::row( array( self::col( 100, $rows, array( 'gap' => 12 ) ) ), array( 'max' => 820 ) ),
			),
			array( 'gap' => 40 )
		);
	}

	/**
	 * About the teacher, the maker or the company.
	 *
	 * @param array $s    badge, title, text, media, points, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_about( array $s, array $look ) {
		$t = self::t( $s, $look );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col( 40, array( self::media( '' !== self::s( $s, 'media' ) ? self::s( $s, 'media' ) : '[Your photo]', $t, $look, array( 'h' => array( 420, 300 ) ) ) ) ),
						self::col(
							60,
							array(
								self::badge( self::s( $s, 'badge' ), $t ),
								self::h( self::s( $s, 'title' ), 2, $t, $look ),
								self::p( self::s( $s, 'text' ), $t ),
								self::items( self::a( $s, 'points' ), $t ),
							),
							array( 'gap' => 18 )
						),
					),
					array( 'gap' => 56 )
				),
			)
		);
	}

	/**
	 * Places for real customer words (never written for you).
	 *
	 * @param array $s    title, count (1–3), tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_quotes( array $s, array $look ) {
		$t     = self::t( $s, $look, 'soft' );
		$count = max( 1, min( 3, isset( $s['count'] ) ? (int) $s['count'] : 3 ) );
		$cols  = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$cols[] = self::col(
				(int) floor( 100 / $count ),
				array(
					self::box(
						$t,
						$look,
						array(
							self::p(
								__( '“[A real customer’s words, added by you once you have them.]”', 'aluleth-funnels' ),
								$t,
								array(
									'color' => $t['ink'],
									'size'  => array( 18, 16 ),
								)
							),
							self::p(
								__( '[Name] · [what they bought]', 'aluleth-funnels' ),
								$t,
								array(
									'size'   => array( 14, 14 ),
									'weight' => 700,
								)
							),
						),
						array( 'gap' => 16 )
					),
				)
			);
		}
		return self::section(
			$t,
			array(
				self::intro( $s, $t, $look ),
				self::row(
					$cols,
					array(
						'gap'    => 20,
						'valign' => 'stretch',
					)
				),
			),
			array( 'gap' => 40 )
		);
	}

	/**
	 * Prices or plans, each card with its button.
	 *
	 * @param array $s    badge, title, text, items [[name, price, text, button]], best (index), note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_offer( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$items = array_slice( self::a( $s, 'items' ), 0, 3 );
		$best  = isset( $s['best'] ) ? (int) $s['best'] : -1;
		$cols  = array();
		foreach ( $items as $i => $item ) {
			$item   = array_values( (array) $item );
			$hi     = $i === $best;
			$ct     = $hi ? self::tone( 'dark', $look ) : $t;
			$cols[] = self::col(
				(int) floor( 100 / max( 1, count( $items ) ) ),
				array(
					self::box(
						$ct,
						$look,
						array(
							self::h( isset( $item[0] ) ? (string) $item[0] : '', 3, $ct, $look ),
							self::h( isset( $item[1] ) ? (string) $item[1] : '', 2, $ct, $look, array( 'size' => array( 36, 30 ) ) ),
							self::p( isset( $item[2] ) ? (string) $item[2] : '', $ct, array( 'size' => array( 15, 15 ) ) ),
							self::btn( isset( $item[3] ) ? (string) $item[3] : __( 'Choose', 'aluleth-funnels' ), $ct, $look, array( 'full' => true ) ),
						),
						array(
							'bg'     => $hi ? $ct['bg'] : $t['card'],
							'gap'    => 14,
							'shadow' => $hi,
							'pad'    => 30,
						)
					),
				)
			);
		}
		return self::section(
			$t,
			array(
				self::intro( $s, $t, $look ),
				self::row(
					$cols,
					array(
						'gap'    => 20,
						'valign' => 'stretch',
					)
				),
				self::p(
					self::s( $s, 'note' ),
					$t,
					array(
						'align' => 'center',
						'size'  => array( 14, 14 ),
					)
				),
			),
			array( 'gap' => 40 )
		);
	}

	/**
	 * Questions and answers.
	 *
	 * @param array $s    title, text, items [[question, answer]], tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_faq( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$items = array();
		foreach ( array_slice( self::a( $s, 'items' ), 0, 10 ) as $item ) {
			$item    = array_values( (array) $item );
			$items[] = array( isset( $item[0] ) ? (string) $item[0] : '', isset( $item[1] ) ? (string) $item[1] : '' );
		}
		return self::section(
			$t,
			array(
				self::intro( $s, $t, $look ),
				self::row(
					array(
						self::col(
							100,
							array(
								array(
									't'     => 'faq',
									'items' => $items,
									'color' => $t['ink'],
									'muted' => $t['muted'],
									'line'  => $t['line'],
								),
							)
						),
					),
					array( 'max' => 820 )
				),
			),
			array( 'gap' => 36 )
		);
	}

	/**
	 * Promise box (refund, guarantee, support).
	 *
	 * @param array $s    badge, title, text, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_guarantee( array $s, array $look ) {
		$t = self::t( $s, $look );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col(
							100,
							array(
								self::box(
									$t,
									$look,
									array(
										self::badge(
											'' !== self::s( $s, 'badge' ) ? self::s( $s, 'badge' ) : __( 'Our promise', 'aluleth-funnels' ),
											$t,
											array(
												'align' => 'center',
												'bg'    => $t['btn'],
												'fg'    => $t['btnFg'],
											)
										),
										self::h(
											self::s( $s, 'title' ),
											2,
											$t,
											$look,
											array(
												'align' => 'center',
												'size'  => array( 32, 26 ),
											)
										),
										self::p( self::s( $s, 'text' ), $t, array( 'align' => 'center' ) ),
									),
									array(
										'align'  => 'center',
										'pad'    => 40,
										'gap'    => 14,
										'border' => $t['mark'],
									)
								),
							)
						),
					),
					array( 'max' => 760 )
				),
			),
			array( 'pad' => array( 72, 48 ) )
		);
	}

	/**
	 * Closing call to action band.
	 *
	 * @param array $s    title, text, cta, note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_cta( array $s, array $look ) {
		$t = self::t( $s, $look, 'accent' );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col(
							100,
							array(
								self::h( self::s( $s, 'title' ), 2, $t, $look, array( 'align' => 'center' ) ),
								self::p(
									self::s( $s, 'text' ),
									$t,
									array(
										'align' => 'center',
										'size'  => array( 19, 17 ),
									)
								),
								self::btn(
									self::s( $s, 'cta' ),
									$t,
									$look,
									array(
										'url'   => self::url( $s ),
										'align' => 'center',
										'size'  => 'lg',
									)
								),
								self::p(
									self::s( $s, 'note' ),
									$t,
									array(
										'align' => 'center',
										'size'  => array( 14, 14 ),
									)
								),
							),
							array(
								'align' => 'center',
								'gap'   => 18,
							)
						),
					),
					array( 'max' => 760 )
				),
			),
			array(
				'align' => 'center',
				'pad'   => array( 96, 64 ),
			)
		);
	}

	/**
	 * Opt-in: the offer and the form (with a cover of the free thing).
	 *
	 * @param array $s    variant (split, card), badge, title, text, points, media, button, note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_optin( array $s, array $look ) {
		$t    = self::t( $s, $look, 'soft' );
		$form = self::box(
			self::tone( 'plain', $look ),
			$look,
			array(
				self::part( 'optin', array( 'button' => self::s( $s, 'button' ) ) ),
				self::p( self::s( $s, 'note' ), self::tone( 'plain', $look ), array( 'size' => array( 13, 13 ) ) ),
			),
			array(
				'pad'    => 28,
				'shadow' => true,
				'bg'     => $look['colors']['card'],
				'border' => $look['colors']['line'],
			)
		);
		$text = array(
			self::badge(
				self::s( $s, 'badge' ),
				$t,
				array(
					'bg' => $t['btn'],
					'fg' => $t['btnFg'],
				)
			),
			self::h( self::s( $s, 'title' ), 1, $t, $look, array( 'size' => array( 48, 34 ) ) ),
			self::p( self::s( $s, 'text' ), $t, array( 'size' => array( 19, 17 ) ) ),
			self::items( self::a( $s, 'points' ), $t ),
		);
		if ( 'card' === self::s( $s, 'variant' ) ) {
			$text[] = $form;
			$kids   = array( self::row( array( self::col( 100, $text, array( 'gap' => 18 ) ) ), array( 'max' => 640 ) ) );
			return self::section( $t, $kids, array( 'pad' => array( 96, 48 ) ) );
		}
		$media = self::s( $s, 'media' );
		$right = array( '' !== $media ? self::media( $media, $t, $look, array( 'h' => array( 220, 180 ) ) ) : null, $form );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col( 52, $text, array( 'gap' => 18 ) ),
						self::col( 48, $right, array( 'gap' => 20 ) ),
					),
					array( 'gap' => 56 )
				),
			),
			array( 'pad' => array( 96, 48 ) )
		);
	}

	/**
	 * Checkout: what they get, then the store checkout, then the promise.
	 *
	 * @param array $s    badge, title, text, points, note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_checkout( array $s, array $look ) {
		$t       = self::t( $s, $look );
		$summary = array();
		if ( self::a( $s, 'points' ) ) {
			$summary = array(
				self::box(
					self::tone( 'soft', $look ),
					$look,
					array(
						self::h( '' !== self::s( $s, 'included' ) ? self::s( $s, 'included' ) : __( 'What you get', 'aluleth-funnels' ), 4, self::tone( 'soft', $look ), $look ),
						self::items( self::a( $s, 'points' ), self::tone( 'soft', $look ), array( 'size' => array( 16, 15 ) ) ),
					),
					array(
						'bg'     => $look['colors']['soft'],
						'border' => '',
						'pad'    => 22,
					)
				),
			);
		}
		return self::section(
			$t,
			array_merge(
				array(
					self::row(
						array(
							self::col(
								100,
								array(
									self::badge( self::s( $s, 'badge' ), $t, array( 'align' => 'center' ) ),
									self::h(
										self::s( $s, 'title' ),
										1,
										$t,
										$look,
										array(
											'size'  => array( 40, 30 ),
											'align' => 'center',
										)
									),
									self::p( self::s( $s, 'text' ), $t, array( 'align' => 'center' ) ),
								),
								array(
									'align' => 'center',
									'gap'   => 12,
								)
							),
						),
						array( 'max' => 720 )
					),
				),
				$summary ? array( self::row( array( self::col( 100, $summary ) ), array( 'max' => 960 ) ) ) : array(),
				array(
					self::row( array( self::col( 100, array( self::part( 'checkout' ) ) ) ), array( 'max' => 1040 ) ),
					self::p(
						self::s( $s, 'note' ),
						$t,
						array(
							'align' => 'center',
							'size'  => array( 14, 14 ),
						)
					),
				)
			),
			array(
				'pad' => array( 64, 40 ),
				'gap' => 28,
			)
		);
	}

	/**
	 * One-click offer after paying.
	 *
	 * @param array $s    badge, title, text, items, media, yes, no, note, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_upsell( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$media = self::s( $s, 'media' );
		$text  = array(
			self::badge(
				'' !== self::s( $s, 'badge' ) ? self::s( $s, 'badge' ) : __( 'Wait – your order is not finished', 'aluleth-funnels' ),
				$t,
				array(
					'bg' => $t['btn'],
					'fg' => $t['btnFg'],
				)
			),
			self::h( self::s( $s, 'title' ), 1, $t, $look, array( 'size' => array( 46, 32 ) ) ),
			self::p( self::s( $s, 'text' ), $t, array( 'size' => array( 19, 17 ) ) ),
			self::items( self::a( $s, 'items' ), $t ),
		);
		$offer = self::part(
			'upsell',
			array(
				'yes'  => self::s( $s, 'yes' ),
				'no'   => self::s( $s, 'no' ),
				'note' => self::s( $s, 'note' ),
			)
		);
		if ( '' === $media ) {
			$text[] = $offer;
			return self::section( $t, array( self::row( array( self::col( 100, $text, array( 'gap' => 18 ) ) ), array( 'max' => 760 ) ) ), array( 'pad' => array( 88, 48 ) ) );
		}
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col( 50, array( self::media( $media, $t, $look, array( 'h' => array( 460, 240 ) ) ) ) ),
						self::col( 50, array_merge( $text, array( $offer ) ), array( 'gap' => 18 ) ),
					),
					array( 'gap' => 56 )
				),
			),
			array( 'pad' => array( 88, 48 ) )
		);
	}

	/**
	 * Thank-you: the order, then what happens next.
	 *
	 * @param array $s    badge, title, text, items [[title, text]], tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_order( array $s, array $look ) {
		$t     = self::t( $s, $look, 'soft' );
		$plain = self::tone( 'plain', $look );
		$next  = array();
		foreach ( array_slice( self::a( $s, 'items' ), 0, 4 ) as $i => $item ) {
			$item   = array_values( (array) $item );
			$next[] = self::col(
				(int) floor( 100 / max( 1, min( 3, count( self::a( $s, 'items' ) ) ) ) ),
				array(
					self::box(
						$t,
						$look,
						array(
							self::badge(
								(string) ( $i + 1 ),
								$t,
								array(
									'bg' => $t['btn'],
									'fg' => $t['btnFg'],
								)
							),
							self::h( isset( $item[0] ) ? (string) $item[0] : '', 3, $t, $look ),
							self::p( isset( $item[1] ) ? (string) $item[1] : '', $t, array( 'size' => array( 15, 15 ) ) ),
						)
					),
				)
			);
		}
		$kids = array(
			self::row(
				array(
					self::col(
						100,
						array(
							self::badge( self::s( $s, 'badge' ), $t, array( 'align' => 'center' ) ),
							self::h(
								self::s( $s, 'title' ),
								1,
								$t,
								$look,
								array(
									'align' => 'center',
									'size'  => array( 48, 34 ),
								)
							),
							self::p(
								self::s( $s, 'text' ),
								$t,
								array(
									'align' => 'center',
									'size'  => array( 19, 17 ),
								)
							),
						),
						array(
							'align' => 'center',
							'gap'   => 14,
						)
					),
				),
				array( 'max' => 720 )
			),
			self::row(
				array(
					self::col(
						100,
						array(
							self::box(
								$plain,
								$look,
								array( self::part( 'order' ) ),
								array(
									'bg'  => $look['colors']['card'],
									'pad' => 8,
								)
							),
						)
					),
				),
				array( 'max' => 720 )
			),
		);
		if ( $next ) {
			$kids[] = self::row(
				array(
					self::col(
						100,
						array(
							self::h(
								'' !== self::s( $s, 'next' ) ? self::s( $s, 'next' ) : __( 'What happens next', 'aluleth-funnels' ),
								2,
								$t,
								$look,
								array(
									'align' => 'center',
									'size'  => array( 30, 24 ),
								)
							),
						),
						array( 'align' => 'center' )
					),
				),
				array( 'max' => 720 )
			);
			foreach ( array_chunk( $next, 3 ) as $chunk ) {
				$kids[] = self::row(
					$chunk,
					array(
						'gap'    => 16,
						'valign' => 'stretch',
						'max'    => 960,
					)
				);
			}
		}
		return self::section(
			$t,
			$kids,
			array(
				'pad'   => array( 80, 48 ),
				'gap'   => 32,
				'align' => 'center',
			)
		);
	}

	/**
	 * Confirmation of a sign-up (webinar, guide): the next steps and an "add to calendar" link.
	 *
	 * @param array $s    badge, title, text, items, calendar (true), cta, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_confirm( array $s, array $look ) {
		$t = self::t( $s, $look, 'soft' );
		return self::section(
			$t,
			array(
				self::row(
					array(
						self::col(
							100,
							array(
								self::badge(
									self::s( $s, 'badge' ),
									$t,
									array(
										'align' => 'center',
										'bg'    => $t['btn'],
										'fg'    => $t['btnFg'],
									)
								),
								self::h(
									self::s( $s, 'title' ),
									1,
									$t,
									$look,
									array(
										'align' => 'center',
										'size'  => array( 48, 34 ),
									)
								),
								self::p(
									self::s( $s, 'text' ),
									$t,
									array(
										'align' => 'center',
										'size'  => array( 19, 17 ),
									)
								),
								! empty( $s['calendar'] ) ? self::part( 'calendar' ) : null,
								self::btn(
									self::s( $s, 'cta' ),
									$t,
									$look,
									array(
										'url'   => self::url( $s ),
										'align' => 'center',
										'size'  => 'lg',
									)
								),
							),
							array(
								'align' => 'center',
								'gap'   => 16,
							)
						),
					),
					array( 'max' => 720 )
				),
				self::a( $s, 'items' ) ? self::row(
					array(
						self::col(
							100,
							array(
								self::box(
									self::tone( 'plain', $look ),
									$look,
									array(
										self::h( '' !== self::s( $s, 'next' ) ? self::s( $s, 'next' ) : __( 'Before we start', 'aluleth-funnels' ), 3, self::tone( 'plain', $look ), $look ),
										self::items( self::a( $s, 'items' ), self::tone( 'plain', $look ), array( 'mark' => 'number' ) ),
									),
									array( 'bg' => $look['colors']['card'] )
								),
							)
						),
					),
					array( 'max' => 640 )
				) : null,
			),
			array(
				'pad'   => array( 96, 56 ),
				'gap'   => 36,
				'align' => 'center',
			)
		);
	}

	/**
	 * A large video place.
	 *
	 * @param array $s    badge, title, text, media, cta, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_video( array $s, array $look ) {
		$t = self::t( $s, $look, 'dark' );
		return self::section(
			$t,
			array(
				self::intro( $s, $t, $look ),
				self::row( array( self::col( 100, array( self::media( '' !== self::s( $s, 'media' ) ? self::s( $s, 'media' ) : __( '[Your video]', 'aluleth-funnels' ), $t, $look, array( 'h' => array( 540, 220 ) ) ) ) ) ), array( 'max' => 960 ) ),
				self::btn(
					self::s( $s, 'cta' ),
					$t,
					$look,
					array(
						'url'   => self::url( $s ),
						'align' => 'center',
						'size'  => 'lg',
					)
				),
			),
			array(
				'gap'   => 32,
				'align' => 'center',
			)
		);
	}

	/**
	 * Image places in a grid (product photos, what is in the box).
	 *
	 * @param array $s    title, text, items (labels), tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_gallery( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$items = array_slice( array_map( 'strval', self::a( $s, 'items' ) ), 0, 6 );
		$cols  = array();
		foreach ( $items as $label ) {
			$cols[] = self::col( (int) floor( 100 / min( 3, max( 1, count( $items ) ) ) ), array( self::media( $label, $t, $look, array( 'h' => array( 280, 220 ) ) ) ) );
		}
		$rows = array();
		foreach ( array_chunk( $cols, 3 ) as $chunk ) {
			$rows[] = self::row( $chunk, array( 'gap' => 16 ) );
		}
		return self::section( $t, array_merge( array( self::intro( $s, $t, $look ) ), $rows ), array( 'gap' => 36 ) );
	}

	/**
	 * Key facts (placeholders for your own figures).
	 *
	 * @param array $s    items [[value, label]], tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_facts( array $s, array $look ) {
		$t     = self::t( $s, $look );
		$items = array_slice( self::a( $s, 'items' ), 0, 4 );
		$cols  = array();
		foreach ( $items as $item ) {
			$item   = array_values( (array) $item );
			$cols[] = self::col(
				(int) floor( 100 / max( 1, count( $items ) ) ),
				array(
					self::h(
						isset( $item[0] ) ? (string) $item[0] : '',
						2,
						$t,
						$look,
						array(
							'align' => 'center',
							'size'  => array( 40, 30 ),
						)
					),
					self::p(
						isset( $item[1] ) ? (string) $item[1] : '',
						$t,
						array(
							'align' => 'center',
							'size'  => array( 15, 14 ),
						)
					),
				),
				array(
					'align' => 'center',
					'gap'   => 4,
				)
			);
		}
		return self::section(
			$t,
			array(
				self::row(
					$cols,
					array(
						'gap'    => 20,
						'mobile' => 'grid',
					)
				),
			),
			array( 'pad' => array( 56, 40 ) )
		);
	}

	/**
	 * Small footer.
	 *
	 * @param array $s    text, tone.
	 * @param array $look Look.
	 * @return array
	 */
	private static function kind_footer( array $s, array $look ) {
		$t = self::t( $s, $look );
		return self::section(
			$t,
			array(
				self::p(
					'' !== self::s( $s, 'text' ) ? self::s( $s, 'text' ) : __( '© [Your brand] · [Legal notice] · [Privacy policy]', 'aluleth-funnels' ),
					$t,
					array(
						'align' => 'center',
						'size'  => array( 13, 13 ),
					)
				),
			),
			array(
				'pad'    => array( 28, 24 ),
				'align'  => 'center',
				'border' => $t['line'],
				'edge'   => 'top',
			)
		);
	}
}
