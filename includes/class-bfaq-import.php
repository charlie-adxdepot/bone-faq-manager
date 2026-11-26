<?php
/**
 * wp-admin: import FAQs from CSV (create + update) and export them back to CSV.
 *
 * Columns: faq_id, faq_question, faq_answer, faq_category.
 * - Rows without faq_id create a new FAQ.
 * - Rows with faq_id update that FAQ; empty cells leave the existing value unchanged.
 * - If faq_id isn't an FAQ on this site (e.g. a file exported from staging), the row
 *   updates the FAQ with the same question, or creates a new one.
 * - faq_category takes one or more category names separated by "|" or ","; missing
 *   categories are created.
 */

defined( 'ABSPATH' ) || exit;

final class BFAQ_Import {

	const COLUMNS = array( 'faq_id', 'faq_question', 'faq_answer', 'faq_category' );

	/** @var array|null Result of the import run on this request, shown on the page. */
	private static $result = null;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bfaq_export', array( __CLASS__, 'export' ) );
	}

	public static function menu() {
		$hook = add_submenu_page(
			'edit.php?post_type=' . BFAQ_POST_TYPE,
			__( 'Import / Export FAQs', 'bone-faq' ),
			__( 'Import / Export', 'bone-faq' ),
			'manage_options',
			'bfaq-import',
			array( __CLASS__, 'page' )
		);
		add_action( 'load-' . $hook, array( __CLASS__, 'handle_upload' ) );
	}

	/* ---------------------------------------------------------------------
	 * Import
	 * ------------------------------------------------------------------- */

	public static function handle_upload() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! isset( $_POST['bfaq_import_nonce'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		check_admin_referer( 'bfaq_import', 'bfaq_import_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import FAQs.', 'bone-faq' ) );
		}

		$file = isset( $_FILES['bfaq_csv'] ) ? $_FILES['bfaq_csv'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::$result = array( 'fatal' => __( 'Please choose a CSV file to upload.', 'bone-faq' ) );
			return;
		}
		if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			self::$result = array( 'fatal' => __( 'The file must be a .csv file.', 'bone-faq' ) );
			return;
		}

		$rows = self::read_csv( $file['tmp_name'] );
		if ( is_wp_error( $rows ) ) {
			self::$result = array( 'fatal' => $rows->get_error_message() );
			return;
		}

		self::$result = self::import_rows( $rows, ! empty( $_POST['bfaq_skip_duplicates'] ) );
	}

	/**
	 * Read a CSV file into a list of rows keyed by column name.
	 *
	 * @return array<int, array<string, string>>|WP_Error Keys are spreadsheet row numbers (header = 1).
	 */
	public static function read_csv( $path ) {
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $raw || '' === trim( $raw ) ) {
			return new WP_Error( 'bfaq_empty', __( 'The CSV file is empty.', 'bone-faq' ) );
		}

		// Excel saves "CSV UTF-8" with a BOM, and plain "CSV" as Windows-1252.
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}

		// Some Excel locales save with semicolons; pick whichever the header line uses.
		$first     = strtok( $raw, "\r\n" );
		$delimiter = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $handle, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		rewind( $handle );

		$header = fgetcsv( $handle, 0, $delimiter, '"', '' );
		$header = array_map(
			function ( $name ) {
				return strtolower( trim( (string) $name ) );
			},
			(array) $header
		);

		if ( ! in_array( 'faq_question', $header, true ) && ! in_array( 'faq_id', $header, true ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error(
				'bfaq_header',
				/* translators: %s: list of column names */
				sprintf( __( 'The first row must contain the column names: %s.', 'bone-faq' ), implode( ', ', self::COLUMNS ) )
			);
		}

		$rows = array();
		$line = 1; // Counts records, not physical lines, so it matches the row number in Excel.
		while ( false !== ( $cells = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) {
			$line++;
			if ( array( null ) === $cells || '' === trim( implode( '', $cells ) ) ) {
				continue; // Blank line.
			}
			$row = array();
			foreach ( $header as $i => $name ) {
				if ( in_array( $name, self::COLUMNS, true ) ) {
					$row[ $name ] = isset( $cells[ $i ] ) ? trim( $cells[ $i ] ) : '';
				}
			}
			$rows[ $line ] = $row;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! $rows ) {
			return new WP_Error( 'bfaq_no_rows', __( 'The CSV file has column names but no FAQ rows.', 'bone-faq' ) );
		}
		return $rows;
	}

	/**
	 * @param array<int, array<string, string>> $rows            Keyed by spreadsheet row number.
	 * @param bool                               $skip_duplicates Skip new rows whose question already exists.
	 */
	public static function import_rows( array $rows, $skip_duplicates ) {
		$result = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
		);

		// New FAQs go after the existing ones, in CSV order.
		$order = self::max_menu_order();

		$existing = array();
		foreach ( get_posts( array( 'post_type' => BFAQ_POST_TYPE, 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
			$existing[ self::question_key( $post->post_title ) ] = $post->ID;
		}

		wp_defer_term_counting( true );

		foreach ( $rows as $line => $row ) {
			$id       = isset( $row['faq_id'] ) ? $row['faq_id'] : '';
			$question = isset( $row['faq_question'] ) ? sanitize_text_field( $row['faq_question'] ) : '';
			$answer   = isset( $row['faq_answer'] ) ? wp_kses_post( $row['faq_answer'] ) : '';
			$cats     = isset( $row['faq_category'] ) ? self::split_categories( $row['faq_category'] ) : array();

			$post = null;
			if ( '' !== $id ) {
				$post = ctype_digit( $id ) ? get_post( (int) $id ) : null;
				if ( ! $post || BFAQ_POST_TYPE !== $post->post_type ) {
					$post = null;
					// The ID came from another site (e.g. exported from staging): match by question instead.
					if ( '' === $question ) {
						/* translators: 1: spreadsheet row number, 2: FAQ ID */
						$result['errors'][] = sprintf( __( 'Row %1$d: no FAQ with ID %2$s and no question to match — row skipped.', 'bone-faq' ), $line, $id );
						continue;
					}
					$key = self::question_key( $question );
					if ( isset( $existing[ $key ] ) ) {
						$post = get_post( $existing[ $key ] );
					}
				}
			}

			if ( $post ) {
				$update = array( 'ID' => $post->ID );
				if ( '' !== $question ) {
					$update['post_title'] = $question;
				}
				if ( '' !== $answer ) {
					$update['post_content'] = $answer;
				}
				if ( count( $update ) > 1 ) {
					$saved = wp_update_post( wp_slash( $update ), true );
					if ( is_wp_error( $saved ) ) {
						/* translators: 1: spreadsheet row number, 2: error message */
						$result['errors'][] = sprintf( __( 'Row %1$d: %2$s', 'bone-faq' ), $line, $saved->get_error_message() );
						continue;
					}
				}
				if ( $cats ) {
					self::set_categories( $post->ID, $cats );
				}
				$result['updated']++;
				continue;
			}

			if ( '' === $question || '' === $answer ) {
				/* translators: %d: spreadsheet row number */
				$result['errors'][] = sprintf( __( 'Row %d: new FAQs need both faq_question and faq_answer — row skipped.', 'bone-faq' ), $line );
				continue;
			}

			$key = self::question_key( $question );
			if ( $skip_duplicates && isset( $existing[ $key ] ) ) {
				$result['skipped']++;
				continue;
			}

			$new_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => BFAQ_POST_TYPE,
						'post_status'  => 'publish',
						'post_title'   => $question,
						'post_content' => $answer,
						'menu_order'   => ++$order,
					)
				),
				true
			);
			if ( is_wp_error( $new_id ) ) {
				/* translators: 1: spreadsheet row number, 2: error message */
				$result['errors'][] = sprintf( __( 'Row %1$d: %2$s', 'bone-faq' ), $line, $new_id->get_error_message() );
				continue;
			}
			if ( $cats ) {
				self::set_categories( $new_id, $cats );
			}
			$existing[ $key ] = $new_id;
			$result['created']++;
		}

		wp_defer_term_counting( false );

		return $result;
	}

	private static function split_categories( $value ) {
		return array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/[|,]/', (string) $value ) ) ) ) );
	}

	/**
	 * Assign categories by name (or slug), creating any that don't exist yet.
	 */
	private static function set_categories( $post_id, array $names ) {
		$term_ids = array();
		foreach ( $names as $name ) {
			$name = sanitize_text_field( $name );
			$term = get_term_by( 'name', $name, BFAQ_TAXONOMY );
			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $name ), BFAQ_TAXONOMY );
			}
			if ( $term ) {
				$term_ids[] = (int) $term->term_id;
				continue;
			}
			$created = wp_insert_term( $name, BFAQ_TAXONOMY );
			if ( ! is_wp_error( $created ) ) {
				$term_ids[] = (int) $created['term_id'];
			}
		}
		wp_set_object_terms( $post_id, $term_ids, BFAQ_TAXONOMY );
	}

	private static function question_key( $question ) {
		return strtolower( preg_replace( '/\s+/', ' ', trim( wp_strip_all_tags( $question ) ) ) );
	}

	private static function max_menu_order() {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash'", BFAQ_POST_TYPE )
		);
	}

	/* ---------------------------------------------------------------------
	 * Export
	 * ------------------------------------------------------------------- */

	public static function export() {
		check_admin_referer( 'bfaq_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export FAQs.', 'bone-faq' ) );
		}

		$posts = get_posts(
			array(
				'post_type'   => BFAQ_POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts' => -1,
				'orderby'     => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bone-faqs-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- BOM so Excel reads UTF-8.
		fputcsv( $out, self::COLUMNS, ',', '"', '' );
		foreach ( $posts as $post ) {
			$terms = get_the_terms( $post, BFAQ_TAXONOMY );
			fputcsv(
				$out,
				array(
					$post->ID,
					$post->post_title,
					$post->post_content,
					$terms && ! is_wp_error( $terms ) ? implode( ' | ', wp_list_pluck( $terms, 'name' ) ) : '',
				),
				',',
				'"',
				''
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------- */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$r = self::$result;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import / Export FAQs', 'bone-faq' ); ?></h1>

			<?php if ( $r && isset( $r['fatal'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $r['fatal'] ); ?></p></div>
			<?php elseif ( $r ) : ?>
				<div class="notice <?php echo $r['errors'] ? 'notice-warning' : 'notice-success'; ?>">
					<p>
						<?php
						printf(
							/* translators: 1: created count, 2: updated count, 3: skipped count */
							esc_html__( 'Import finished: %1$d created, %2$d updated, %3$d skipped as duplicates.', 'bone-faq' ),
							(int) $r['created'],
							(int) $r['updated'],
							(int) $r['skipped']
						);
						?>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . BFAQ_POST_TYPE ) ); ?>"><?php esc_html_e( 'View FAQs', 'bone-faq' ); ?></a>
					</p>
					<?php if ( $r['errors'] ) : ?>
						<ul style="list-style:disc;margin-left:20px">
							<?php foreach ( $r['errors'] as $error ) : ?>
								<li><?php echo esc_html( $error ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="card" style="max-width:none">
				<h2><?php esc_html_e( 'Import from CSV', 'bone-faq' ); ?></h2>
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'bfaq_import', 'bfaq_import_nonce' ); ?>
					<p><input type="file" name="bfaq_csv" accept=".csv,text/csv" required /></p>
					<p><label><input type="checkbox" name="bfaq_skip_duplicates" value="1" checked /> <?php esc_html_e( 'Skip new rows whose question already exists', 'bone-faq' ); ?></label></p>
					<?php submit_button( __( 'Import FAQs', 'bone-faq' ), 'primary', 'submit', false ); ?>
				</form>

				<h3><?php esc_html_e( 'CSV format', 'bone-faq' ); ?></h3>
				<p><?php esc_html_e( 'The first row must hold the column names. Column order doesn\'t matter.', 'bone-faq' ); ?></p>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th><?php esc_html_e( 'Column', 'bone-faq' ); ?></th><th><?php esc_html_e( 'What it does', 'bone-faq' ); ?></th></tr></thead>
					<tbody>
						<tr><td><code>faq_id</code></td><td><?php esc_html_e( 'Leave empty (or leave the column out) to add a new FAQ. Fill it in to update that existing FAQ — get IDs from the export below. If the ID isn\'t found on this site (e.g. a file exported from another site), the FAQ with the same question is updated, or a new one is created.', 'bone-faq' ); ?></td></tr>
						<tr><td><code>faq_question</code></td><td><?php esc_html_e( 'The question. Required for new FAQs.', 'bone-faq' ); ?></td></tr>
						<tr><td><code>faq_answer</code></td><td><?php esc_html_e( 'The answer. Required for new FAQs. Line breaks and basic HTML (links, bold, lists) are kept.', 'bone-faq' ); ?></td></tr>
						<tr><td><code>faq_category</code></td><td><?php esc_html_e( 'Category name, e.g. Delivery. Separate several with | or a comma. Missing categories are created.', 'bone-faq' ); ?></td></tr>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'When updating, an empty cell keeps the FAQ\'s current value; a filled category cell replaces the FAQ\'s categories. New FAQs are published straight away and added after the existing ones, in the order of the file. Files saved from Excel ("CSV UTF-8" or plain "CSV") and Google Sheets work.', 'bone-faq' ); ?></p>
			</div>

			<div class="card" style="max-width:none">
				<h2><?php esc_html_e( 'Export to CSV', 'bone-faq' ); ?></h2>
				<p><?php esc_html_e( 'Download every FAQ in the same format, including faq_id. Edit the file and import it again to update FAQs in bulk.', 'bone-faq' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bfaq_export' ), 'bfaq_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'bone-faq' ); ?></a></p>
			</div>
		</div>
		<?php
	}
}
