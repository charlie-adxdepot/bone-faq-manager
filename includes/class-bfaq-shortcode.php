<?php
/**
 * [bone_faq] shortcode and FAQPage structured data.
 */

defined( 'ABSPATH' ) || exit;

final class BFAQ_Shortcode {

	/** @var int Shortcode instances rendered on this request (keeps element IDs unique). */
	private static $instance = 0;

	/** @var array<int, array{q: string, a: string}> FAQs collected for JSON-LD, keyed by post ID. */
	private static $schema = array();

	public static function init() {
		add_shortcode( 'bone_faq', array( __CLASS__, 'render' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_schema' ), 20 );
	}

	public static function render( $atts, $content = '', $tag = 'bone_faq' ) {
		$s = BFAQ_Plugin::settings();

		$a = shortcode_atts(
			array(
				'category'         => '',
				'exclude_category' => '',
				'ids'              => '',
				'limit'            => -1,
				'orderby'          => 'menu_order',
				'order'            => 'ASC',
				'eyebrow'          => $s['eyebrow'],
				'title'            => $s['title'],
				'intro'            => $s['intro'],
				'heading_tag'      => 'h2',
				'search'           => 'yes',
				'filters'          => 'yes',
				'placeholder'      => $s['search_placeholder'],
				'all_label'        => $s['all_label'],
				'no_results'       => $s['no_results'],
				'accordion'        => 'multiple',
				'open_first'       => 'no',
				'theme'            => $s['theme'],
				'card'             => 'yes',
				'accent'           => $s['accent'],
				'accent_text'      => $s['accent_text'],
				'contact'          => $s['contact_enabled'] ? 'yes' : 'no',
				'contact_title'    => $s['contact_title'],
				'contact_text'     => $s['contact_text'],
				'button_text'      => $s['button_text'],
				'button_url'       => $s['button_url'],
				'button_new_tab'   => $s['button_new_tab'] ? 'yes' : 'no',
				'schema'           => $s['schema'] ? 'yes' : 'no',
				'class'            => '',
			),
			$atts,
			$tag
		);

		$faqs = self::query( $a );
		if ( ! $faqs ) {
			return current_user_can( 'edit_posts' )
				? '<p class="bfaq-notice">' . esc_html__( 'Bone FAQ: no published FAQs match this shortcode.', 'bone-faq' ) . '</p>'
				: '';
		}

		BFAQ_Plugin::enqueue_assets();
		self::$instance++;
		$uid = 'bfaq-' . self::$instance;

		// Collect the categories used by the FAQs being shown, for the filter pills.
		$terms = array();
		$items = array();
		foreach ( $faqs as $post ) {
			$post_terms = get_the_terms( $post, BFAQ_TAXONOMY );
			$slugs      = array();
			if ( $post_terms && ! is_wp_error( $post_terms ) ) {
				foreach ( $post_terms as $term ) {
					$terms[ $term->term_id ] = $term;
					$slugs[]                 = $term->slug;
				}
			}
			$items[] = array(
				'post'   => $post,
				'slugs'  => $slugs,
				'answer' => self::answer_html( $post ),
			);
		}
		$terms = self::sort_terms( $terms );

		$show_search  = self::yes( $a['search'] );
		$show_filters = self::yes( $a['filters'] ) && count( $terms ) > 1;
		$open_first   = self::yes( $a['open_first'] );
		$heading_tag  = in_array( $a['heading_tag'], array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $a['heading_tag'] : 'h2';
		$theme        = in_array( $a['theme'], array( 'dark', 'light', 'inherit' ), true ) ? $a['theme'] : 'light';

		$classes = array( 'bfaq', 'bfaq--' . $theme );
		if ( ! self::yes( $a['card'] ) ) {
			$classes[] = 'bfaq--flat';
		}
		foreach ( preg_split( '/\s+/', (string) $a['class'], -1, PREG_SPLIT_NO_EMPTY ) as $extra ) {
			$classes[] = sanitize_html_class( $extra );
		}

		$style  = '';
		$accent = sanitize_hex_color( $a['accent'] );
		$accent_text = sanitize_hex_color( $a['accent_text'] );
		if ( $accent ) {
			$style .= '--bfaq-accent:' . $accent . ';';
		}
		if ( $accent_text ) {
			$style .= '--bfaq-accent-text:' . $accent_text . ';';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" id="<?php echo esc_attr( $uid ); ?>" data-accordion="<?php echo 'single' === $a['accordion'] ? 'single' : 'multiple'; ?>"<?php echo $style ? ' style="' . esc_attr( $style ) . '"' : ''; ?>>
			<?php if ( $a['eyebrow'] || $a['title'] || $a['intro'] ) : ?>
				<div class="bfaq__header">
					<?php if ( $a['eyebrow'] ) : ?>
						<p class="bfaq__eyebrow"><?php echo esc_html( $a['eyebrow'] ); ?></p>
					<?php endif; ?>
					<?php if ( $a['title'] ) : ?>
						<<?php echo $heading_tag; // phpcs:ignore WordPress.Security.EscapeOutput -- whitelisted above. ?> class="bfaq__title"><?php echo esc_html( $a['title'] ); ?></<?php echo $heading_tag; // phpcs:ignore ?>>
					<?php endif; ?>
					<?php if ( $a['intro'] ) : ?>
						<p class="bfaq__intro"><?php echo wp_kses( $a['intro'], self::inline_html() ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $show_search ) : ?>
				<div class="bfaq__search">
					<label class="bfaq__sr" for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Search FAQs', 'bone-faq' ); ?></label>
					<input type="search" class="bfaq__search-input" id="<?php echo esc_attr( $uid ); ?>-search" placeholder="<?php echo esc_attr( $a['placeholder'] ); ?>" autocomplete="off" />
				</div>
			<?php endif; ?>

			<?php if ( $show_filters ) : ?>
				<div class="bfaq__filters" role="group" aria-label="<?php esc_attr_e( 'Filter by category', 'bone-faq' ); ?>">
					<button type="button" class="bfaq__pill is-active" data-filter="*" aria-pressed="true"><?php echo esc_html( $a['all_label'] ); ?></button>
					<?php foreach ( $terms as $term ) : ?>
						<button type="button" class="bfaq__pill" data-filter="<?php echo esc_attr( $term->slug ); ?>" aria-pressed="false"><?php echo esc_html( $term->name ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="bfaq__list">
				<?php foreach ( $items as $i => $item ) : ?>
					<?php
					$post    = $item['post'];
					$item_id = 1 === self::$instance ? 'faq-' . $post->post_name : $uid . '-' . $post->post_name;
					?>
					<details class="bfaq__item" id="<?php echo esc_attr( $item_id ); ?>" data-cats="<?php echo esc_attr( implode( ' ', $item['slugs'] ) ); ?>"<?php echo ( $open_first && 0 === $i ) ? ' open' : ''; ?>>
						<summary class="bfaq__q">
							<span class="bfaq__q-text"><?php echo esc_html( get_the_title( $post ) ); ?></span>
							<span class="bfaq__icon" aria-hidden="true"></span>
						</summary>
						<div class="bfaq__a"><?php echo $item['answer']; // phpcs:ignore WordPress.Security.EscapeOutput -- post content, filtered like the_content. ?></div>
					</details>
				<?php endforeach; ?>
			</div>

			<p class="bfaq__empty" role="status" hidden><?php echo esc_html( $a['no_results'] ); ?></p>

			<?php if ( self::yes( $a['contact'] ) && ( $a['contact_title'] || $a['contact_text'] || ( $a['button_text'] && $a['button_url'] ) ) ) : ?>
				<div class="bfaq__contact">
					<?php if ( $a['contact_title'] ) : ?>
						<p class="bfaq__contact-title"><?php echo esc_html( $a['contact_title'] ); ?></p>
					<?php endif; ?>
					<?php if ( $a['contact_text'] ) : ?>
						<p class="bfaq__contact-text"><?php echo wp_kses( $a['contact_text'], self::inline_html() ); ?></p>
					<?php endif; ?>
					<?php if ( $a['button_text'] && $a['button_url'] ) : ?>
						<a class="bfaq__button" href="<?php echo esc_url( $a['button_url'] ); ?>"<?php echo self::yes( $a['button_new_tab'] ) ? ' target="_blank" rel="noopener"' : ''; ?>>
							<span><?php echo esc_html( $a['button_text'] ); ?></span>
							<svg class="bfaq__button-icon" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M3 9 9 3M4 3h5v5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php

		if ( self::yes( $a['schema'] ) ) {
			foreach ( $items as $item ) {
				self::$schema[ $item['post']->ID ] = array(
					'q' => wp_strip_all_tags( get_the_title( $item['post'] ) ),
					'a' => self::schema_answer( $item['answer'] ),
				);
			}
		}

		return trim( ob_get_clean() );
	}

	/**
	 * @return WP_Post[]
	 */
	private static function query( array $a ) {
		$order   = 'DESC' === strtoupper( (string) $a['order'] ) ? 'DESC' : 'ASC';
		$orderby = array(
			'menu_order' => array( 'menu_order' => $order, 'title' => 'ASC' ),
			'title'      => array( 'title' => $order ),
			'date'       => array( 'date' => $order ),
			'modified'   => array( 'modified' => $order ),
			'rand'       => 'rand',
		);

		$args = array(
			'post_type'      => BFAQ_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => (int) $a['limit'] > 0 ? (int) $a['limit'] : -1,
			'orderby'        => isset( $orderby[ $a['orderby'] ] ) ? $orderby[ $a['orderby'] ] : $orderby['menu_order'],
			'no_found_rows'  => true,
		);

		$ids = array_filter( array_map( 'absint', explode( ',', (string) $a['ids'] ) ) );
		if ( $ids ) {
			$args['post__in'] = $ids;
			$args['orderby']  = 'post__in';
		}

		$tax_query = array();
		$include   = self::slugs( $a['category'] );
		$exclude   = self::slugs( $a['exclude_category'] );
		if ( $include ) {
			$tax_query[] = array( 'taxonomy' => BFAQ_TAXONOMY, 'field' => 'slug', 'terms' => $include );
		}
		if ( $exclude ) {
			$tax_query[] = array( 'taxonomy' => BFAQ_TAXONOMY, 'field' => 'slug', 'terms' => $exclude, 'operator' => 'NOT IN' );
		}
		if ( $tax_query ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		$query = new WP_Query( apply_filters( 'bfaq_query_args', $args, $a ) );
		return $query->posts;
	}

	/**
	 * Render an answer the way the_content would, without running third-party
	 * the_content filters (share buttons, related posts etc. don't belong in an FAQ).
	 */
	private static function answer_html( WP_Post $post ) {
		$content = $post->post_content;

		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$content = do_blocks( $content );
		} else {
			$content = wpautop( wptexturize( $content ) );
			$content = shortcode_unautop( $content );
		}
		$content = do_shortcode( $content );

		if ( function_exists( 'wp_filter_content_tags' ) ) {
			$content = wp_filter_content_tags( $content );
		}

		return apply_filters( 'bfaq_answer_html', $content, $post );
	}

	private static function schema_answer( $html ) {
		$html = wp_kses( $html, array(
			'a'      => array( 'href' => true ),
			'p'      => array(),
			'br'     => array(),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'h2'     => array(),
			'h3'     => array(),
			'h4'     => array(),
		) );
		return trim( preg_replace( '/\s+/', ' ', $html ) );
	}

	public static function print_schema() {
		if ( ! self::$schema || is_admin() || ( isset( $_GET['elementor-preview'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$entities = array();
		foreach ( self::$schema as $faq ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $faq['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $faq['a'],
				),
			);
		}

		$data = apply_filters(
			'bfaq_schema',
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $entities,
			)
		);

		if ( $data ) {
			echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
		}
	}

	/**
	 * Sort by the admin-set category order, then by name.
	 */
	private static function sort_terms( array $terms ) {
		$terms = array_values( $terms );
		usort(
			$terms,
			function ( $x, $y ) {
				$ox = (int) get_term_meta( $x->term_id, 'bfaq_order', true );
				$oy = (int) get_term_meta( $y->term_id, 'bfaq_order', true );
				return $ox === $oy ? strcasecmp( $x->name, $y->name ) : $ox - $oy;
			}
		);
		return $terms;
	}

	private static function slugs( $list ) {
		return array_filter( array_map( 'sanitize_title', explode( ',', (string) $list ) ) );
	}

	private static function yes( $value ) {
		return in_array( strtolower( (string) $value ), array( 'yes', '1', 'true', 'on' ), true );
	}

	public static function inline_html() {
		return array(
			'a'      => array( 'href' => true, 'target' => true, 'rel' => true ),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);
	}
}
