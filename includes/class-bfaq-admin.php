<?php
/**
 * wp-admin: settings page, list columns, category ordering.
 */

defined( 'ABSPATH' ) || exit;

final class BFAQ_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BFAQ_FILE ), array( __CLASS__, 'action_links' ) );

		// FAQ editing: classic editor, clearer labels.
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_block_editor' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'answer_label' ) );

		// FAQ list table.
		add_filter( 'manage_' . BFAQ_POST_TYPE . '_posts_columns', array( __CLASS__, 'post_columns' ) );
		add_action( 'manage_' . BFAQ_POST_TYPE . '_posts_custom_column', array( __CLASS__, 'post_column' ), 10, 2 );
		add_filter( 'manage_edit-' . BFAQ_POST_TYPE . '_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'default_admin_order' ) );

		// Category order + shortcode column.
		add_action( BFAQ_TAXONOMY . '_add_form_fields', array( __CLASS__, 'term_add_field' ) );
		add_action( BFAQ_TAXONOMY . '_edit_form_fields', array( __CLASS__, 'term_edit_field' ) );
		add_action( 'created_' . BFAQ_TAXONOMY, array( __CLASS__, 'save_term_order' ) );
		add_action( 'edited_' . BFAQ_TAXONOMY, array( __CLASS__, 'save_term_order' ) );
		add_filter( 'manage_edit-' . BFAQ_TAXONOMY . '_columns', array( __CLASS__, 'term_columns' ) );
		add_filter( 'manage_' . BFAQ_TAXONOMY . '_custom_column', array( __CLASS__, 'term_column' ), 10, 3 );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . BFAQ_POST_TYPE,
			__( 'FAQ Settings & Shortcode', 'bone-faq' ),
			__( 'Settings & Shortcode', 'bone-faq' ),
			'manage_options',
			'bfaq-settings',
			array( __CLASS__, 'settings_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'bfaq_settings_group',
			BFAQ_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? wp_unslash( $input ) : array();
		$inline  = BFAQ_Shortcode::inline_html();
		$text    = array( 'eyebrow', 'title', 'search_placeholder', 'all_label', 'no_results', 'contact_title', 'button_text' );
		$out     = array();

		foreach ( $text as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		}
		$out['intro']          = isset( $input['intro'] ) ? wp_kses( $input['intro'], $inline ) : '';
		$out['contact_text']   = isset( $input['contact_text'] ) ? wp_kses( $input['contact_text'], $inline ) : '';
		$out['theme']          = isset( $input['theme'] ) && in_array( $input['theme'], array( 'dark', 'light', 'inherit' ), true ) ? $input['theme'] : 'light';
		$out['accent']         = ! empty( $input['accent_custom'] ) ? (string) sanitize_hex_color( $input['accent'] ) : '';
		$out['accent_text']    = ! empty( $input['accent_custom'] ) ? (string) sanitize_hex_color( $input['accent_text'] ) : '';
		$out['button_url']     = isset( $input['button_url'] ) ? esc_url_raw( $input['button_url'] ) : '';
		$out['contact_enabled'] = empty( $input['contact_enabled'] ) ? 0 : 1;
		$out['button_new_tab'] = empty( $input['button_new_tab'] ) ? 0 : 1;
		$out['schema']         = empty( $input['schema'] ) ? 0 : 1;

		return $out;
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = BFAQ_Plugin::settings();
		$name = BFAQ_OPTION;

		$text_field = function ( $key, $label, $desc = '', $type = 'text' ) use ( $s, $name ) {
			printf(
				'<tr><th scope="row"><label for="bfaq-%1$s">%2$s</label></th><td><input type="%5$s" class="regular-text" id="bfaq-%1$s" name="%3$s[%1$s]" value="%4$s" />%6$s</td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $name ),
				esc_attr( $s[ $key ] ),
				esc_attr( $type ),
				$desc ? '<p class="description">' . esc_html( $desc ) . '</p>' : ''
			);
		};
		$textarea = function ( $key, $label ) use ( $s, $name ) {
			printf(
				'<tr><th scope="row"><label for="bfaq-%1$s">%2$s</label></th><td><textarea class="large-text" rows="2" id="bfaq-%1$s" name="%3$s[%1$s]">%4$s</textarea><p class="description">%5$s</p></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $name ),
				esc_textarea( $s[ $key ] ),
				esc_html__( 'Allowed HTML: links, bold, italic, line breaks.', 'bone-faq' )
			);
		};
		$checkbox = function ( $key, $label, $text ) use ( $s, $name ) {
			printf(
				'<tr><th scope="row">%2$s</th><td><label><input type="checkbox" name="%3$s[%1$s]" value="1" %4$s /> %5$s</label></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $name ),
				checked( ! empty( $s[ $key ] ), true, false ),
				esc_html( $text )
			);
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'FAQ Settings & Shortcode', 'bone-faq' ); ?></h1>

			<div class="card" style="max-width:none">
				<h2><?php esc_html_e( 'How to display your FAQs', 'bone-faq' ); ?></h2>
				<p><?php esc_html_e( 'Paste the shortcode into any page, post, widget or Elementor "Shortcode" widget:', 'bone-faq' ); ?></p>
				<p><input type="text" readonly class="large-text code" value="[bone_faq]" onclick="this.select()" /></p>
				<p><?php esc_html_e( 'The settings below are the defaults. Every one of them can be overridden per shortcode, for example:', 'bone-faq' ); ?></p>
				<p><input type="text" readonly class="large-text code" value='[bone_faq category="delivery,orders" title="Delivery FAQs" filters="no" contact="no"]' onclick="this.select()" /></p>
				<details>
					<summary style="cursor:pointer"><strong><?php esc_html_e( 'All shortcode options', 'bone-faq' ); ?></strong></summary>
					<table class="widefat striped" style="margin-top:10px">
						<thead><tr><th><?php esc_html_e( 'Attribute', 'bone-faq' ); ?></th><th><?php esc_html_e( 'What it does', 'bone-faq' ); ?></th></tr></thead>
						<tbody>
							<?php
							$rows = array(
								'category="delivery,orders"' => __( 'Only show FAQs from these category slugs.', 'bone-faq' ),
								'exclude_category="returns"' => __( 'Hide FAQs from these category slugs.', 'bone-faq' ),
								'ids="12,45,7"'              => __( 'Show only these FAQs, in this order.', 'bone-faq' ),
								'limit="5"'                  => __( 'Maximum number of FAQs (default: all).', 'bone-faq' ),
								'orderby="menu_order"'       => __( 'menu_order (the FAQ "Order" field), title, date, modified or rand. Use with order="ASC|DESC".', 'bone-faq' ),
								'eyebrow / title / intro'    => __( 'Header text. Set to "" to hide, e.g. eyebrow="".', 'bone-faq' ),
								'heading_tag="h2"'           => __( 'HTML tag for the title (h1–h6, p, div).', 'bone-faq' ),
								'search="yes"'               => __( 'Show the search box (yes/no).', 'bone-faq' ),
								'filters="yes"'              => __( 'Show category filter buttons (yes/no). Hidden automatically when there is only one category.', 'bone-faq' ),
								'placeholder / all_label / no_results' => __( 'Search placeholder, "All" button label, and the no-results message.', 'bone-faq' ),
								'accordion="multiple"'       => __( 'multiple = several answers can be open; single = opening one closes the others.', 'bone-faq' ),
								'open_first="no"'            => __( 'Open the first answer on page load (yes/no).', 'bone-faq' ),
								'theme="light"'              => __( 'light (Bone cream), dark (Bone charcoal), or inherit (transparent, uses your theme\'s colours).', 'bone-faq' ),
								'card="yes"'                 => __( 'yes = cream (or charcoal) panel with padding; no = no box/padding (good inside Elementor sections).', 'bone-faq' ),
								'accent="#ffba59" accent_text="#1e1e1e"' => __( 'Colours of the active filter button and contact button.', 'bone-faq' ),
								'contact="yes"'              => __( 'Show the "Still have a question?" block (yes/no).', 'bone-faq' ),
								'contact_title / contact_text / button_text / button_url / button_new_tab' => __( 'Contact block content.', 'bone-faq' ),
								'schema="yes"'               => __( 'Output FAQPage structured data (JSON-LD) for search engines and AI answers.', 'bone-faq' ),
								'class="my-class"'           => __( 'Extra CSS class(es) on the wrapper.', 'bone-faq' ),
							);
							foreach ( $rows as $attr => $desc ) {
								printf( '<tr><td><code>%s</code></td><td>%s</td></tr>', esc_html( $attr ), esc_html( $desc ) );
							}
							?>
						</tbody>
					</table>
					<p><?php esc_html_e( 'Tip: link straight to a question with #faq-{question-slug} — it opens automatically.', 'bone-faq' ); ?></p>
				</details>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'bfaq_settings_group' ); ?>

				<h2 class="title"><?php esc_html_e( 'Header & search', 'bone-faq' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$text_field( 'eyebrow', __( 'Eyebrow text', 'bone-faq' ), __( 'Small text above the title. Leave empty to hide.', 'bone-faq' ) );
					$text_field( 'title', __( 'Title', 'bone-faq' ) );
					$textarea( 'intro', __( 'Intro text', 'bone-faq' ) );
					$text_field( 'search_placeholder', __( 'Search placeholder', 'bone-faq' ) );
					$text_field( 'all_label', __( '"All" filter label', 'bone-faq' ) );
					$text_field( 'no_results', __( 'No results message', 'bone-faq' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Appearance', 'bone-faq' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bfaq-theme"><?php esc_html_e( 'Colour scheme', 'bone-faq' ); ?></label></th>
						<td>
							<select id="bfaq-theme" name="<?php echo esc_attr( $name ); ?>[theme]">
								<option value="dark" <?php selected( $s['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark (Bone charcoal)', 'bone-faq' ); ?></option>
								<option value="light" <?php selected( $s['theme'], 'light' ); ?>><?php esc_html_e( 'Light (Bone cream)', 'bone-faq' ); ?></option>
								<option value="inherit" <?php selected( $s['theme'], 'inherit' ); ?>><?php esc_html_e( 'Inherit from theme (transparent)', 'bone-faq' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Accent colours', 'bone-faq' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[accent_custom]" value="1" <?php checked( (bool) $s['accent'] || (bool) $s['accent_text'] ); ?> /> <?php esc_html_e( 'Use custom accent colours (otherwise the colour scheme default is used)', 'bone-faq' ); ?></label>
							<p>
								<label><?php esc_html_e( 'Background', 'bone-faq' ); ?> <input type="color" name="<?php echo esc_attr( $name ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ? $s['accent'] : '#ffba59' ); ?>" /></label>
								&nbsp;
								<label><?php esc_html_e( 'Text', 'bone-faq' ); ?> <input type="color" name="<?php echo esc_attr( $name ); ?>[accent_text]" value="<?php echo esc_attr( $s['accent_text'] ? $s['accent_text'] : '#1e1e1e' ); ?>" /></label>
							</p>
							<p class="description"><?php esc_html_e( 'Used by the active filter button and the contact button.', 'bone-faq' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Contact block', 'bone-faq' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$checkbox( 'contact_enabled', __( 'Show contact block', 'bone-faq' ), __( 'Show "Still have a question?" below the FAQs', 'bone-faq' ) );
					$text_field( 'contact_title', __( 'Heading', 'bone-faq' ) );
					$textarea( 'contact_text', __( 'Text', 'bone-faq' ) );
					$text_field( 'button_text', __( 'Button label', 'bone-faq' ) );
					$text_field( 'button_url', __( 'Button link', 'bone-faq' ), __( 'The button is hidden until a link is set.', 'bone-faq' ), 'url' );
					$checkbox( 'button_new_tab', __( 'New tab', 'bone-faq' ), __( 'Open the button link in a new tab', 'bone-faq' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'SEO', 'bone-faq' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $checkbox( 'schema', __( 'Structured data', 'bone-faq' ), __( 'Output FAQPage schema (JSON-LD) for the FAQs shown on a page. Turn off if your SEO plugin already adds FAQ schema for the same questions.', 'bone-faq' ) ); ?>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . BFAQ_POST_TYPE . '&page=bfaq-settings' ) ) . '">' . esc_html__( 'Settings', 'bone-faq' ) . '</a>'
		);
		return $links;
	}

	/* ---------------------------------------------------------------------
	 * FAQ editing
	 * ------------------------------------------------------------------- */

	public static function use_block_editor( $use, $post_type ) {
		return BFAQ_POST_TYPE === $post_type ? false : $use;
	}

	public static function title_placeholder( $text, $post ) {
		return BFAQ_POST_TYPE === $post->post_type ? __( 'Type the question', 'bone-faq' ) : $text;
	}

	public static function answer_label( $post ) {
		if ( BFAQ_POST_TYPE === $post->post_type ) {
			echo '<h2 style="padding:16px 0 4px;font-size:14px;font-weight:600">' . esc_html__( 'Answer', 'bone-faq' ) . '</h2>';
		}
	}

	public static function post_columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out['bfaq_order'] = __( 'Order', 'bone-faq' );
			}
			$out[ $key ] = 'title' === $key ? __( 'Question', 'bone-faq' ) : $label;
		}
		return $out;
	}

	public static function post_column( $column, $post_id ) {
		if ( 'bfaq_order' === $column ) {
			echo (int) get_post_field( 'menu_order', $post_id );
		}
	}

	public static function sortable_columns( $columns ) {
		$columns['bfaq_order'] = 'menu_order';
		return $columns;
	}

	public static function default_admin_order( $query ) {
		if ( ! $query->is_main_query() || BFAQ_POST_TYPE !== $query->get( 'post_type' ) || $query->get( 'orderby' ) ) {
			return;
		}
		global $pagenow;
		if ( 'edit.php' === $pagenow ) {
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Categories
	 * ------------------------------------------------------------------- */

	public static function term_add_field() {
		?>
		<div class="form-field">
			<label for="bfaq-order"><?php esc_html_e( 'Filter order', 'bone-faq' ); ?></label>
			<input type="number" name="bfaq_order" id="bfaq-order" value="0" step="1" style="width:6em" />
			<p><?php esc_html_e( 'Position of this category\'s filter button (lowest first).', 'bone-faq' ); ?></p>
		</div>
		<?php
		wp_nonce_field( 'bfaq_term_order', 'bfaq_term_nonce' );
	}

	public static function term_edit_field( $term ) {
		?>
		<tr class="form-field">
			<th scope="row"><label for="bfaq-order"><?php esc_html_e( 'Filter order', 'bone-faq' ); ?></label></th>
			<td>
				<input type="number" name="bfaq_order" id="bfaq-order" value="<?php echo (int) get_term_meta( $term->term_id, 'bfaq_order', true ); ?>" step="1" style="width:6em" />
				<p class="description"><?php esc_html_e( 'Position of this category\'s filter button (lowest first).', 'bone-faq' ); ?></p>
				<?php wp_nonce_field( 'bfaq_term_order', 'bfaq_term_nonce' ); ?>
			</td>
		</tr>
		<?php
	}

	public static function save_term_order( $term_id ) {
		if ( ! isset( $_POST['bfaq_order'], $_POST['bfaq_term_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['bfaq_term_nonce'] ), 'bfaq_term_order' )
			|| ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		update_term_meta( $term_id, 'bfaq_order', (int) $_POST['bfaq_order'] );
	}

	public static function term_columns( $columns ) {
		unset( $columns['description'] );
		$columns['bfaq_order']     = __( 'Order', 'bone-faq' );
		$columns['bfaq_shortcode'] = __( 'Shortcode', 'bone-faq' );
		return $columns;
	}

	public static function term_column( $content, $column, $term_id ) {
		if ( 'bfaq_order' === $column ) {
			return (string) (int) get_term_meta( $term_id, 'bfaq_order', true );
		}
		if ( 'bfaq_shortcode' === $column ) {
			$term = get_term( $term_id, BFAQ_TAXONOMY );
			return $term && ! is_wp_error( $term )
				? '<code>[bone_faq category="' . esc_html( $term->slug ) . '"]</code>'
				: $content;
		}
		return $content;
	}
}
