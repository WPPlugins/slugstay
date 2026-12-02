<?php
/**
 * Static file records, rewrite rules, and serving.
 *
 * @package Slugstay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin runtime.
 */
class Slugstay_Plugin {

	const POST_TYPE    = 'slugstay_file';
	const META_SLUG    = 'slugstay_public_path';
	const META_FILE    = 'slugstay_source_file';
	const OPTION_MIMES = 'slugstay_allowed_mimes';
	const OPTION_RULES = 'slugstay_rewrite_rules';
	const QUERY_VAR    = 'slugstay_file_id';
	const MENU_SLUG    = 'slugstay_settings';

	/**
	 * Singleton.
	 *
	 * @var Slugstay_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether rewrite rules need to be rebuilt before the request ends.
	 *
	 * @var bool
	 */
	private $rules_dirty = false;

	/**
	 * Get the plugin instance.
	 *
	 * @return Slugstay_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_bootstrap_rules' ), 20 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'template_redirect' ), 1 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_post' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_before_delete_post' ) );
		add_action( 'shutdown', array( $this, 'persist_rewrite_rules_if_needed' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_slugstay_check_path', array( $this, 'ajax_check_path' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_admin_columns' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ) );
	}

	/**
	 * Activation: default upload types and a current rewrite set.
	 */
	public function on_activate() {
		$this->register_post_type();
		if ( false === get_option( self::OPTION_MIMES, false ) ) {
			add_option( self::OPTION_MIMES, array( 'pdf', 'json', 'txt' ) );
		}
		$this->persist_rewrite_rules();
	}

	/**
	 * Deactivation: remove rewrite rules without deleting records.
	 */
	public function on_deactivate() {
		$this->rules_dirty = false;
		$this->remove_managed_rewrite_rules();
		delete_option( self::OPTION_RULES );
		flush_rewrite_rules( false );
	}

	/**
	 * Register the static file record type. Only administrators can publish.
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Slugstay', 'slugstay' ),
			'singular_name'      => __( 'Static File', 'slugstay' ),
			'add_new'            => __( 'Add New', 'slugstay' ),
			'add_new_item'       => __( 'Add New Static File', 'slugstay' ),
			'edit_item'          => __( 'Edit Static File', 'slugstay' ),
			'new_item'           => __( 'New Static File', 'slugstay' ),
			'view_item'          => __( 'View Static File', 'slugstay' ),
			'search_items'       => __( 'Search Static Files', 'slugstay' ),
			'not_found'          => __( 'No static files found.', 'slugstay' ),
			'not_found_in_trash' => __( 'No static files found in Trash.', 'slugstay' ),
			'all_items'          => __( 'All Static Files', 'slugstay' ),
			'menu_name'          => __( 'Slugstay', 'slugstay' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'has_archive'         => false,
				'delete_with_user'    => false,
				'capability_type'     => 'post',
				'capabilities'        => $this->administrator_capabilities(),
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
			)
		);
	}

	/**
	 * Primitive capabilities for this record type.
	 *
	 * Meta capabilities (edit_post, read_post, delete_post) must keep their
	 * normal names. Mapping those to manage_options registers manage_options
	 * as a meta capability, and WordPress then denies every manage_options
	 * check, including an administrator editing a record.
	 *
	 * @return array<string, string>
	 */
	private function administrator_capabilities() {
		$caps = array(
			'edit_posts',
			'edit_others_posts',
			'delete_posts',
			'publish_posts',
			'read_private_posts',
			'delete_private_posts',
			'delete_published_posts',
			'delete_others_posts',
			'edit_private_posts',
			'edit_published_posts',
			'create_posts',
		);
		return array_fill_keys( $caps, 'manage_options' );
	}

	/**
	 * Register the public query var used by rewrite rules.
	 *
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Add rewrite rules from the stored set. This does not query records.
	 */
	public function register_rewrite_rules() {
		$rules = get_option( self::OPTION_RULES, array() );
		if ( ! is_array( $rules ) ) {
			return;
		}
		$this->install_rewrite_rules( $rules );
	}

	/**
	 * Build the stored rule set once after an upgrade that predates it.
	 */
	public function maybe_bootstrap_rules() {
		if ( false === get_option( self::OPTION_RULES, false ) ) {
			$this->persist_rewrite_rules();
		}
	}

	/**
	 * Rebuild rules at the end of a request that changed a record.
	 */
	public function persist_rewrite_rules_if_needed() {
		if ( ! $this->rules_dirty ) {
			return;
		}
		$this->rules_dirty = false;
		$this->persist_rewrite_rules();
	}

	/**
	 * Remember that a record's public status may have changed.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post object.
	 */
	public function on_status_change( $new_status, $old_status, $post ) {
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type && $new_status !== $old_status ) {
			$this->mark_rules_dirty();
		}
	}

	/**
	 * Remember that a record is about to be deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_before_delete_post( $post_id ) {
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			$this->mark_rules_dirty();
		}
	}

	/**
	 * Flag rewrite rules for a rebuild.
	 */
	private function mark_rules_dirty() {
		$this->rules_dirty = true;
	}

	/**
	 * Store published public paths and flush only when the set changes.
	 */
	public function persist_rewrite_rules() {
		$rules    = $this->collect_rewrite_rules();
		$existing = get_option( self::OPTION_RULES, false );
		$changed  = $existing !== $rules;

		if ( false === $existing ) {
			add_option( self::OPTION_RULES, $rules, '', true );
		} elseif ( $changed ) {
			update_option( self::OPTION_RULES, $rules );
		}

		if ( $changed ) {
			$this->install_rewrite_rules( $rules );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Published records as public-path and ID pairs.
	 *
	 * Paths are stored as list items so a numeric path is not cast to an array key.
	 *
	 * @return array<int, array{path: string, id: int}>
	 */
	private function collect_rewrite_rules() {
		$ids = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		$rules = array();
		$seen  = array();
		foreach ( $ids as $post_id ) {
			$stored = get_post_meta( $post_id, self::META_SLUG, true );
			$path   = $this->sanitize_public_path( is_string( $stored ) ? $stored : '' );
			if ( is_wp_error( $path ) || isset( $seen[ $path ] ) ) {
				continue;
			}
			$seen[ $path ] = true;
			$rules[]       = array(
				'path' => $path,
				'id'   => (int) $post_id,
			);
		}
		return $rules;
	}

	/**
	 * Replace this plugin's in-memory rewrite rules.
	 *
	 * @param array<int, array{path: string, id: int}> $rules Published path and record ID pairs.
	 */
	private function install_rewrite_rules( $rules ) {
		$this->remove_managed_rewrite_rules();
		if ( ! is_array( $rules ) ) {
			return;
		}
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['path'] ) || ! is_string( $rule['path'] ) || '' === $rule['path'] ) {
				continue;
			}
			add_rewrite_rule( $this->public_path_regex( $rule['path'] ), 'index.php?' . self::QUERY_VAR . '=' . absint( $rule['id'] ), 'top' );
		}
	}

	/**
	 * Remove rewrite rules this plugin added during the current request.
	 */
	private function remove_managed_rewrite_rules() {
		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof WP_Rewrite || ! is_array( $wp_rewrite->extra_rules_top ) ) {
			return;
		}
		foreach ( $wp_rewrite->extra_rules_top as $regex => $query ) {
			if ( is_string( $query ) && false !== strpos( $query, self::QUERY_VAR . '=' ) ) {
				unset( $wp_rewrite->extra_rules_top[ $regex ] );
			}
		}
	}

	/**
	 * Case-insensitive exact match, including common encodings of spaces.
	 *
	 * @param string $path Public path.
	 * @return string
	 */
	private function public_path_regex( $path ) {
		$quoted = preg_quote( $path, '/' );
		if ( false !== strpos( $quoted, ' ' ) ) {
			$quoted = str_replace( ' ', '(?: |%20|\\+)', $quoted );
		}
		return '(?i)^' . $quoted . '$';
	}

	/**
	 * Serve a published record whose source file stays inside uploads.
	 */
	public function template_redirect() {
		$post_id = absint( get_query_var( self::QUERY_VAR ) );
		if ( ! $post_id ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			$this->send_not_found();
		}

		$file_url = get_post_meta( $post_id, self::META_FILE, true );
		$path     = $this->resolve_upload_file( is_string( $file_url ) ? $file_url : '' );
		if ( '' === $path ) {
			$this->send_not_found();
		}

		$mime = $this->detect_mime( $path );
		if ( '' === $mime || $this->is_blocked_mime( $mime ) ) {
			$this->send_not_found();
		}

		$size  = filesize( $path );
		$mtime = filemtime( $path );
		if ( false === $size || false === $mtime ) {
			$this->send_not_found();
		}

		$etag          = '"' . md5( $path . '|' . $size . '|' . $mtime ) . '"';
		$last_modified = gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT';
		$filename      = $this->disposition_filename( $path );
		$mime          = $this->header_value( $mime );

		if ( $this->is_not_modified( $etag, $mtime ) ) {
			status_header( 304 );
			$this->send_cache_headers( $etag, $last_modified );
			exit;
		}

		status_header( 200 );
		$this->send_header( 'Content-Type', $this->content_type_header( $mime ) );
		$this->send_header( 'Content-Length', (string) $size );
		$this->send_header( 'Content-Disposition', 'inline; filename="' . $filename . '"' );
		$this->send_cache_headers( $etag, $last_modified );
		$this->output_file( $path );
		exit;
	}

	/**
	 * Send the file body through the WordPress filesystem API.
	 *
	 * @param string $path Absolute path inside the uploads directory.
	 */
	private function output_file( $path ) {
		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}

		$filesystem = new WP_Filesystem_Direct( false );
		$contents   = $filesystem->get_contents( $path );
		if ( ! is_string( $contents ) ) {
			$this->send_not_found();
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file body, not HTML.
		echo $contents;
	}

	/**
	 * Uncached 404 that does not reveal which check failed.
	 */
	private function send_not_found() {
		status_header( 404 );
		nocache_headers();
		$this->send_header( 'Content-Type', 'text/plain; charset=UTF-8' );
		$this->send_header( 'X-Content-Type-Options', 'nosniff' );
		echo esc_html__( 'File not found', 'slugstay' );
		exit;
	}

	/**
	 * Cache validators for a successful response.
	 *
	 * @param string $etag          Quoted validator.
	 * @param string $last_modified HTTP date.
	 */
	private function send_cache_headers( $etag, $last_modified ) {
		$this->send_header( 'Cache-Control', 'public, max-age=3600' );
		$this->send_header( 'ETag', $etag );
		$this->send_header( 'Last-Modified', $last_modified );
		$this->send_header( 'X-Content-Type-Options', 'nosniff' );
	}

	/**
	 * Whether the request's validators match this file.
	 *
	 * @param string $etag  Quoted validator.
	 * @param int    $mtime File modification time.
	 * @return bool
	 */
	private function is_not_modified( $etag, $mtime ) {
		$none_match = $this->request_header( 'If-None-Match' );
		if ( '' !== $none_match ) {
			return $this->etag_matches( $etag, $none_match );
		}

		$modified_since = $this->request_header( 'If-Modified-Since' );
		if ( '' === $modified_since ) {
			return false;
		}
		$since = strtotime( $modified_since );
		return false !== $since && $mtime <= $since;
	}

	/**
	 * Compare a computed ETag with the request header without echoing that header.
	 *
	 * @param string $etag   Quoted validator.
	 * @param string $header If-None-Match value.
	 * @return bool
	 */
	private function etag_matches( $etag, $header ) {
		$parts = explode( ',', $header );
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( 0 === strpos( $part, 'W/' ) ) {
				$part = trim( substr( $part, 2 ) );
			}
			if ( $part === $etag ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Read a request header and strip line breaks.
	 *
	 * @param string $name Header name.
	 * @return string
	 */
	private function request_header( $name ) {
		$key = 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) );
		if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return '';
		}
		return $this->header_value( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
	}

	/**
	 * Strip header injection characters.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	private function header_value( $value ) {
		return str_replace( array( "\r", "\n", "\0" ), '', (string) $value );
	}

	/**
	 * Send one header line.
	 *
	 * @param string $name  Header name.
	 * @param string $value Header value.
	 */
	private function send_header( $name, $value ) {
		header( $this->header_value( $name ) . ': ' . $this->header_value( $value ), true );
	}

	/**
	 * Safe download filename.
	 *
	 * @param string $path Absolute file path.
	 * @return string
	 */
	private function disposition_filename( $path ) {
		$name = sanitize_file_name( wp_basename( $path ) );
		$name = str_replace( array( '"', '\\' ), '', $this->header_value( $name ) );
		if ( '' === $name ) {
			$name = 'file';
		}
		return $name;
	}

	/**
	 * Resolve a URL to a real file inside the uploads directory.
	 *
	 * @param string $url Source file URL.
	 * @return string Absolute path, or an empty string when the URL is not servable.
	 */
	private function resolve_upload_file( $url ) {
		if ( ! is_string( $url ) || '' === $url || false !== strpos( $url, "\0" ) ) {
			return '';
		}

		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return '';
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['baseurl'] ) || empty( $upload['basedir'] ) ) {
			return '';
		}

		$base_parts = wp_parse_url( $upload['baseurl'] );
		$url_parts  = wp_parse_url( $url );
		if ( ! is_array( $base_parts ) || ! is_array( $url_parts ) ) {
			return '';
		}
		if ( empty( $base_parts['host'] ) || empty( $url_parts['host'] ) ) {
			return '';
		}
		if ( 0 !== strcasecmp( $base_parts['host'], $url_parts['host'] ) ) {
			return '';
		}

		$base_port = isset( $base_parts['port'] ) ? (int) $base_parts['port'] : 0;
		$url_port  = isset( $url_parts['port'] ) ? (int) $url_parts['port'] : 0;
		if ( $base_port !== $url_port ) {
			return '';
		}

		$scheme = isset( $url_parts['scheme'] ) ? strtolower( (string) $url_parts['scheme'] ) : '';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}

		$base_path = isset( $base_parts['path'] ) ? rawurldecode( (string) $base_parts['path'] ) : '';
		$url_path  = isset( $url_parts['path'] ) ? rawurldecode( (string) $url_parts['path'] ) : '';
		if ( false !== strpos( $base_path, "\0" ) || false !== strpos( $url_path, "\0" ) ) {
			return '';
		}

		$base_path = untrailingslashit( $base_path );
		if ( '' === $base_path || 0 !== strpos( $url_path, $base_path ) ) {
			return '';
		}

		$remainder = substr( $url_path, strlen( $base_path ) );
		if ( '' !== $remainder && '/' !== $remainder[0] ) {
			return '';
		}

		$relative = ltrim( $remainder, '/' );
		if ( '' === $relative ) {
			return '';
		}

		$candidate = wp_normalize_path( trailingslashit( $upload['basedir'] ) . $relative );
		$real_base = realpath( $upload['basedir'] );
		$real_file = realpath( $candidate );
		if ( false === $real_base || false === $real_file ) {
			return '';
		}

		$real_base   = wp_normalize_path( $real_base );
		$real_file   = wp_normalize_path( $real_file );
		$base_prefix = trailingslashit( $real_base );
		if ( 0 !== strpos( $real_file, $base_prefix ) ) {
			return '';
		}
		if ( ! is_file( $real_file ) ) {
			return '';
		}
		if ( $this->is_blocked_extension( $real_file ) ) {
			return '';
		}

		return $real_file;
	}

	/**
	 * Extensions that can execute or render as active content.
	 *
	 * @return array<int, string>
	 */
	private function blocked_extensions() {
		return array(
			'php',
			'php3',
			'php4',
			'php5',
			'php7',
			'php8',
			'pht',
			'phtml',
			'phar',
			'phps',
			'cgi',
			'js',
			'html',
			'htm',
			'xhtml',
			'svg',
			'svgz',
			'xml',
			'htaccess',
			'htpasswd',
		);
	}

	/**
	 * Whether a filename ends in a blocked extension.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private function is_blocked_extension( $path ) {
		$extension = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $extension, $this->blocked_extensions(), true );
	}

	/**
	 * MIME type used for the response.
	 *
	 * Mapped from the filename, not the upload allow-list. A public request
	 * has no upload capability, and that list can drop types such as text.
	 *
	 * @param string $path Absolute file path.
	 * @return string
	 */
	private function detect_mime( $path ) {
		$checked = wp_check_filetype( $path, $this->mime_types_for_serving() );
		$mime    = ! empty( $checked['type'] ) ? (string) $checked['type'] : '';
		if ( '' === $mime && function_exists( 'mime_content_type' ) ) {
			$detected = mime_content_type( $path );
			if ( is_string( $detected ) ) {
				$mime = $detected;
			}
		}
		if ( '' === $mime ) {
			$mime = 'application/octet-stream';
		}
		$mime  = strtolower( $this->header_value( $mime ) );
		$parts = explode( ';', $mime, 2 );
		$mime  = trim( $parts[0] );
		// `/` is the delimiter because `#` is a legal MIME token. A `#`
		// delimiter ends the pattern at that token, the match fails for every
		// type, and the response becomes application/octet-stream.
		if ( ! preg_match( '/^[a-z0-9!#$&^_.+-]+\/[a-z0-9!#$&^_.+-]+$/', $mime ) ) {
			return 'application/octet-stream';
		}
		return $mime;
	}

	/**
	 * Types a public response may advertise, independent of upload permission.
	 *
	 * @return array<string, string>
	 */
	private function mime_types_for_serving() {
		$core = function_exists( 'wp_get_mime_types' ) ? wp_get_mime_types() : array();
		if ( ! is_array( $core ) ) {
			$core = array();
		}
		return $this->supported_mime_types() + $core;
	}

	/**
	 * Content-Type header value. Text includes a charset so browsers render it.
	 *
	 * @param string $mime MIME type without parameters.
	 * @return string
	 */
	private function content_type_header( $mime ) {
		if ( 0 === strpos( $mime, 'text/' ) ) {
			return $mime . '; charset=UTF-8';
		}
		return $mime;
	}

	/**
	 * MIME types that must not be served inline from the site origin.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	private function is_blocked_mime( $mime ) {
		$blocked = array(
			'text/html',
			'application/xhtml+xml',
			'image/svg+xml',
			'application/javascript',
			'text/javascript',
			'application/x-javascript',
			'application/xml',
			'text/xml',
			'application/x-httpd-php',
			'application/x-php',
			'text/x-php',
		);
		return in_array( strtolower( $mime ), $blocked, true );
	}

	/**
	 * Validate a public path.
	 *
	 * @param string $path Raw or stored path. Callers unslash request input first.
	 * @return string|WP_Error Sanitized path, or an error.
	 */
	private function sanitize_public_path( $path ) {
		$path = is_string( $path ) ? $path : '';
		$path = str_replace( "\0", '', $path );
		$path = str_replace( '\\', '/', $path );
		$path = trim( $path );
		$path = trim( $path, '/' );
		$path = preg_replace( '#/+#', '/', $path );
		if ( ! is_string( $path ) ) {
			$path = '';
		}
		if ( function_exists( 'mb_strtolower' ) ) {
			$path = mb_strtolower( $path, 'UTF-8' );
		} else {
			$path = strtolower( $path );
		}

		if ( '' === $path ) {
			return new WP_Error(
				'slugstay_empty_path',
				__( 'Enter a public path, such as ads.txt or pdfs/report.pdf.', 'slugstay' )
			);
		}
		if ( ! preg_match( '/^[a-z0-9._\/ -]+$/', $path ) ) {
			return new WP_Error(
				'slugstay_invalid_path',
				__( 'Public paths may contain only letters, numbers, spaces, and the characters / . - _.', 'slugstay' )
			);
		}

		$segments = explode( '/', $path );
		foreach ( $segments as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment || '.' === $segment[0] ) {
				return new WP_Error(
					'slugstay_invalid_path',
					__( 'Public paths cannot contain empty folders, parent references, or hidden segments.', 'slugstay' )
				);
			}
		}

		if ( $this->is_reserved_public_path( $path ) ) {
			return new WP_Error(
				'slugstay_reserved_path',
				__( 'That public path is reserved by WordPress. Choose a different path.', 'slugstay' )
			);
		}

		return $path;
	}

	/**
	 * Whether a path would shadow a WordPress entry point.
	 *
	 * @param string $path Lowercase public path.
	 * @return bool
	 */
	private function is_reserved_public_path( $path ) {
		$reserved = array(
			'wp-admin',
			'wp-login.php',
			'wp-cron.php',
			'xmlrpc.php',
			'wp-json',
			'wp-content',
			'wp-includes',
			'wp-signup.php',
			'wp-activate.php',
		);
		foreach ( $reserved as $entry ) {
			if ( $path === $entry || 0 === strpos( $path, $entry . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Another static file that already uses this public path.
	 *
	 * @param string $path       Sanitized public path.
	 * @param int    $exclude_id Record to ignore.
	 * @return int
	 */
	private function conflicting_record_id( $path, $exclude_id = 0 ) {
		$ids = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
		foreach ( $ids as $post_id ) {
			if ( (int) $post_id === (int) $exclude_id ) {
				continue;
			}
			$stored = get_post_meta( $post_id, self::META_SLUG, true );
			$other  = $this->sanitize_public_path( is_string( $stored ) ? $stored : '' );
			if ( ! is_wp_error( $other ) && $other === $path ) {
				return (int) $post_id;
			}
		}
		return 0;
	}

	/**
	 * Existing content that already answers this path.
	 *
	 * @param string $path Sanitized public path.
	 * @return int
	 */
	private function content_collision_id( $path ) {
		$found = url_to_postid( home_url( '/' . ltrim( $path, '/' ) ) );
		if ( $found ) {
			$post = get_post( $found );
			if ( $post instanceof WP_Post && self::POST_TYPE !== $post->post_type ) {
				return (int) $found;
			}
		}

		$page = get_page_by_path( $path );
		if ( $page instanceof WP_Post && self::POST_TYPE !== $page->post_type ) {
			return (int) $page->ID;
		}
		return 0;
	}

	/**
	 * Full public URL for a path.
	 *
	 * @param string $path Public path.
	 * @return string
	 */
	private function public_url( $path ) {
		$encoded = array();
		foreach ( explode( '/', ltrim( $path, '/' ) ) as $segment ) {
			$encoded[] = rawurlencode( $segment );
		}
		return untrailingslashit( home_url( '/' . implode( '/', $encoded ) ) );
	}

	/**
	 * Editor fields for the public path and source file.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'slugstay_details',
			__( 'Static File Details', 'slugstay' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the public path and source file fields.
	 *
	 * @param WP_Post $post Current record.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'slugstay_save_meta', 'slugstay_meta_nonce' );

		$stored_path = get_post_meta( $post->ID, self::META_SLUG, true );
		$stored_file = get_post_meta( $post->ID, self::META_FILE, true );
		$path        = is_string( $stored_path ) ? $stored_path : '';
		$file        = is_string( $stored_file ) ? $stored_file : '';
		$path_input  = $this->sanitize_public_path( $path );
		if ( ! is_wp_error( $path_input ) ) {
			$path = $path_input;
		}

		echo '<p><label for="slugstay-public-path">' . esc_html__( 'Public path (no leading slash). Example: pdfs/report.pdf', 'slugstay' ) . '</label><br />';
		echo '<input type="text" id="slugstay-public-path" name="slugstay_public_path" value="' . esc_attr( $path ) . '" class="widefat" /></p>';
		echo '<p><button type="button" class="button slugstay-copy-url">' . esc_html__( 'Copy public URL', 'slugstay' ) . '</button></p>';

		if ( '' !== $path && is_wp_error( $path_input ) ) {
			echo '<div class="notice notice-error inline slugstay-source-error"><p>' . esc_html( $path_input->get_error_message() ) . '</p></div>';
		}

		echo '<p><label for="slugstay-source-file">' . esc_html__( 'Source file URL from the uploads directory', 'slugstay' ) . '</label><br />';
		echo '<input type="text" id="slugstay-source-file" name="slugstay_source_file" value="' . esc_attr( $file ) . '" class="large-text" /> ';
		echo '<button type="button" class="button" id="slugstay-select-file">' . esc_html__( 'Select / Upload', 'slugstay' ) . '</button></p>';

		if ( '' !== $file ) {
			$resolved = $this->resolve_upload_file( $file );
			if ( '' === $resolved ) {
				echo '<div class="notice notice-error inline slugstay-source-error"><p>' . esc_html__( 'This source file is not an existing file inside the uploads directory, so it will not be served.', 'slugstay' ) . '</p></div>';
			} else {
				echo '<p>' . esc_html__( 'Current file:', 'slugstay' ) . ' <a href="' . esc_url( $file ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( wp_basename( $resolved ) ) . '</a></p>';
			}
		}

		echo '<p class="description">' . esc_html__( 'The public path is served from this site. The source file must already be in the uploads directory. Save the record to refresh the mapping.', 'slugstay' ) . '</p>';
	}

	/**
	 * Save the public path and source file.
	 *
	 * @param int     $post_id Record ID.
	 * @param WP_Post $post    Record.
	 */
	public function save_post( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return;
		}

		$nonce = isset( $_POST['slugstay_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['slugstay_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'slugstay_save_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw_path = isset( $_POST['slugstay_public_path'] ) ? sanitize_text_field( wp_unslash( $_POST['slugstay_public_path'] ) ) : '';
		$path     = $this->sanitize_public_path( $raw_path );

		if ( is_wp_error( $path ) ) {
			if ( 'slugstay_empty_path' === $path->get_error_code() && 'publish' !== $post->post_status ) {
				$path = '';
			} else {
				$this->store_notices( array( array( 'error', $path->get_error_message() ) ) );
				$this->force_draft( $post_id, $post );
				$this->mark_rules_dirty();
				return;
			}
		}

		if ( '' !== $path ) {
			$conflict = $this->conflicting_record_id( $path, $post_id );
			if ( $conflict ) {
				$this->store_notices(
					array(
						array(
							'error',
							sprintf(
								/* translators: 1: public path, 2: record ID */
								__( 'A static file with the public path "%1$s" already exists (record %2$d). Choose a unique path.', 'slugstay' ),
								$path,
								$conflict
							),
						),
					)
				);
				$this->force_draft( $post_id, $post );
				$this->mark_rules_dirty();
				return;
			}
		}

		$submitted_file = isset( $_POST['slugstay_source_file'] ) ? esc_url_raw( wp_unslash( $_POST['slugstay_source_file'] ) ) : '';
		if ( ! is_string( $submitted_file ) ) {
			$submitted_file = '';
		}
		$existing_file = get_post_meta( $post_id, self::META_FILE, true );
		if ( ! is_string( $existing_file ) ) {
			$existing_file = '';
		}
		$file_url = '' !== $submitted_file ? $submitted_file : $existing_file;

		if ( '' !== $submitted_file && '' === $this->resolve_upload_file( $submitted_file ) ) {
			$this->reject_source_file( $post_id, $post, $path );
			return;
		}

		if ( 'publish' === $post->post_status && ( '' === $path || '' === $file_url || '' === $this->resolve_upload_file( $file_url ) ) ) {
			$message = '' === $path
				? __( 'Enter a public path, such as ads.txt or pdfs/report.pdf.', 'slugstay' )
				: __( 'The source file must be an existing file inside the uploads directory.', 'slugstay' );
			$this->store_notices( array( array( 'error', $message ) ) );
			if ( '' !== $path ) {
				update_post_meta( $post_id, self::META_SLUG, $path );
			}
			$this->force_draft( $post_id, $post );
			$this->mark_rules_dirty();
			return;
		}

		$notices = array();
		if ( '' !== $path ) {
			$collision = $this->content_collision_id( $path );
			if ( $collision ) {
				$notices[] = array(
					'warning',
					sprintf(
						/* translators: 1: public path, 2: content ID */
						__( 'The public path "%1$s" matches existing content (ID %2$d). Visitors may see the static file instead of that content.', 'slugstay' ),
						$path,
						$collision
					),
				);
			}
		}

		update_post_meta( $post_id, self::META_SLUG, $path );
		if ( '' !== $submitted_file ) {
			update_post_meta( $post_id, self::META_FILE, $submitted_file );
		}
		if ( $notices ) {
			$this->store_notices( $notices );
		}
		$this->mark_rules_dirty();
	}

	/**
	 * Keep a bad source URL out of the record.
	 *
	 * @param int     $post_id Record ID.
	 * @param WP_Post $post    Record.
	 * @param string  $path    Sanitized public path, possibly empty.
	 */
	private function reject_source_file( $post_id, $post, $path ) {
		$this->store_notices(
			array(
				array(
					'error',
					__( 'The source file must be an existing file inside the uploads directory.', 'slugstay' ),
				),
			)
		);
		update_post_meta( $post_id, self::META_SLUG, $path );
		$this->force_draft( $post_id, $post );
		$this->mark_rules_dirty();
	}

	/**
	 * Stop a record from staying published when its path or file is unusable.
	 *
	 * @param int     $post_id Record ID.
	 * @param WP_Post $post    Record.
	 */
	private function force_draft( $post_id, $post ) {
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		remove_action( 'save_post', array( $this, 'save_post' ), 10 );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);
		add_action( 'save_post', array( $this, 'save_post' ), 10, 2 );
	}

	/**
	 * Store admin notices for the current user.
	 *
	 * @param array<int, array{0: string, 1: string}> $notices Notice type and message pairs.
	 */
	private function store_notices( $notices ) {
		set_transient( 'slugstay_notices_' . get_current_user_id(), $notices, 60 );
	}

	/**
	 * Show path and file notices once after a save redirect.
	 */
	public function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key     = 'slugstay_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			if ( ! is_array( $notice ) || empty( $notice[1] ) || ! is_string( $notice[1] ) ) {
				continue;
			}
			$type = ( isset( $notice[0] ) && 'warning' === $notice[0] ) ? 'warning' : 'error';
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				esc_html( $notice[1] )
			);
		}
	}

	/**
	 * Enqueue the editor, list, and settings assets.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen      = get_current_screen();
		$is_editor   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		$is_list     = ( 'edit.php' === $hook );
		$is_settings = ( ( self::POST_TYPE . '_page_' . self::MENU_SLUG ) === $hook );
		$is_record   = $screen && self::POST_TYPE === $screen->post_type && ( $is_editor || $is_list );

		if ( ! $is_settings && ! $is_record ) {
			return;
		}

		wp_enqueue_style( 'slugstay-admin', plugins_url( 'assets/admin.css', SLUGSTAY_PLUGIN_FILE ), array(), SLUGSTAY_VERSION );

		if ( ! $is_record ) {
			return;
		}

		if ( $is_editor ) {
			wp_enqueue_media();
		}

		wp_enqueue_script( 'slugstay-admin', plugins_url( 'assets/admin.js', SLUGSTAY_PLUGIN_FILE ), array( 'jquery' ), SLUGSTAY_VERSION, true );
		wp_localize_script(
			'slugstay-admin',
			'slugstayAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'slugstay_check_path' ),
				'homeUrl' => home_url( '/' ),
				'i18n'    => array(
					'selectTitle' => __( 'Select or Upload File', 'slugstay' ),
					'useFile'     => __( 'Use this file', 'slugstay' ),
					'copied'      => __( 'Copied', 'slugstay' ),
				),
			)
		);
	}

	/**
	 * Live check for public paths.
	 */
	public function ajax_check_path() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to do that.', 'slugstay' ),
				),
				403
			);
		}
		if ( ! check_ajax_referer( 'slugstay_check_path', 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed.', 'slugstay' ),
				),
				403
			);
		}

		$raw     = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$path    = $this->sanitize_public_path( $raw );

		if ( is_wp_error( $path ) ) {
			if ( 'slugstay_empty_path' === $path->get_error_code() ) {
				wp_send_json_success(
					array(
						'message' => '',
						'level'   => '',
					)
				);
			}
			wp_send_json_success(
				array(
					'message' => $path->get_error_message(),
					'level'   => 'error',
				)
			);
		}

		$conflict = $this->conflicting_record_id( $path, $post_id );
		if ( $conflict ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: public path, 2: record ID */
						__( 'A static file with the public path "%1$s" already exists (record %2$d). Choose a unique path.', 'slugstay' ),
						$path,
						$conflict
					),
					'level'   => 'error',
				)
			);
		}

		$collision = $this->content_collision_id( $path );
		if ( $collision ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: public path, 2: content ID */
						__( 'The public path "%1$s" matches existing content (ID %2$d). Visitors may see the static file instead of that content.', 'slugstay' ),
						$path,
						$collision
					),
					'level'   => 'warning',
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => '',
				'level'   => '',
			)
		);
	}

	/**
	 * Add the public URL and source file columns.
	 *
	 * @param array<string, string> $columns List columns.
	 * @return array<string, string>
	 */
	public function add_admin_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $title ) {
			$new[ $key ] = $title;
			if ( 'title' === $key ) {
				$new['public_url'] = __( 'Public URL', 'slugstay' );
				$new['file_url']   = __( 'File URL', 'slugstay' );
			}
		}
		return $new;
	}

	/**
	 * Render a custom list column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Record ID.
	 */
	public function render_admin_columns( $column, $post_id ) {
		if ( 'public_url' === $column ) {
			$stored = get_post_meta( $post_id, self::META_SLUG, true );
			$path   = $this->sanitize_public_path( is_string( $stored ) ? $stored : '' );
			if ( is_wp_error( $path ) ) {
				echo '&mdash;';
				return;
			}
			$url = $this->public_url( $path );
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
			echo '<button type="button" class="button button-small slugstay-copy-url" data-url="' . esc_attr( $url ) . '">' . esc_html__( 'Copy', 'slugstay' ) . '</button>';
			return;
		}

		if ( 'file_url' === $column ) {
			$file = get_post_meta( $post_id, self::META_FILE, true );
			if ( is_string( $file ) && '' !== $file ) {
				echo '<a href="' . esc_url( $file ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $file ) . '</a>';
				return;
			}
			echo '&mdash;';
		}
	}

	/**
	 * Settings screen under the static file menu.
	 */
	public function admin_menu() {
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			__( 'Settings', 'slugstay' ),
			__( 'Settings', 'slugstay' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register the upload-type option. The sanitize callback is the only writer of submitted values.
	 */
	public function register_settings() {
		register_setting(
			self::MENU_SLUG,
			self::OPTION_MIMES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_allowed_mimes' ),
				'default'           => array( 'pdf', 'json', 'txt' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Keep only known, inactive extensions.
	 *
	 * @param mixed $input Submitted extensions.
	 * @return array<int, string>
	 */
	public function sanitize_allowed_mimes( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			$existing = get_option( self::OPTION_MIMES, array() );
			return is_array( $existing ) ? $existing : array();
		}
		if ( ! is_array( $input ) ) {
			return array();
		}

		$known = array_keys( $this->supported_mime_types() );
		$clean = array();
		foreach ( $input as $extension ) {
			if ( ! is_string( $extension ) ) {
				continue;
			}
			$extension = sanitize_key( $extension );
			if ( '' === $extension || ! in_array( $extension, $known, true ) ) {
				continue;
			}
			$clean[] = $extension;
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Settings screen.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'slugstay' ) );
		}

		$current = $this->allowed_extensions();
		$types   = $this->supported_mime_types();
		ksort( $types );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Slugstay Settings', 'slugstay' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::MENU_SLUG ); ?>
				<input type="hidden" name="slugstay_allowed_mimes[]" value="" />
				<table class="form-table" role="presentation">
					<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Additional upload types', 'slugstay' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><span><?php esc_html_e( 'Additional upload types', 'slugstay' ); ?></span></legend>
								<div class="slugstay-mimes-grid">
									<?php foreach ( $types as $ext => $mime ) : ?>
										<div class="slugstay-mime-item">
											<label>
												<input type="checkbox" name="slugstay_allowed_mimes[]" value="<?php echo esc_attr( $ext ); ?>" <?php checked( in_array( $ext, $current, true ) ); ?> />
												<strong><?php echo esc_html( $ext ); ?></strong>
											</label>
											<code><?php echo esc_html( $mime ); ?></code>
										</div>
									<?php endforeach; ?>
								</div>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Checked types are added to the Media Library upload list. WordPress defaults stay allowed. SVG and XML are not offered.', 'slugstay' ); ?></p>
						</td>
					</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save Changes', 'slugstay' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Extensions this plugin may add. A missing option uses the original pdf, json, and txt set.
	 *
	 * @return array<int, string>
	 */
	private function allowed_extensions() {
		$stored = get_option( self::OPTION_MIMES, false );
		if ( false === $stored ) {
			return array( 'pdf', 'json', 'txt' );
		}
		if ( ! is_array( $stored ) ) {
			return array();
		}
		return array_values( array_intersect( array_keys( $this->supported_mime_types() ), $stored ) );
	}

	/**
	 * File types the settings screen can add. Active formats are omitted.
	 *
	 * @return array<string, string>
	 */
	private function supported_mime_types() {
		return array(
			'pdf'    => 'application/pdf',
			'doc'    => 'application/msword',
			'docx'   => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'    => 'application/vnd.ms-excel',
			'xlsx'   => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ppt'    => 'application/vnd.ms-powerpoint',
			'pptx'   => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'rtf'    => 'application/rtf',
			'odt'    => 'application/vnd.oasis.opendocument.text',
			'ods'    => 'application/vnd.oasis.opendocument.spreadsheet',
			'odp'    => 'application/vnd.oasis.opendocument.presentation',
			'epub'   => 'application/epub+zip',
			'json'   => 'application/json',
			'jsonld' => 'application/ld+json',
			'csv'    => 'text/csv',
			'txt'    => 'text/plain',
			'md'     => 'text/markdown',
			'ics'    => 'text/calendar',
			'bmp'    => 'image/bmp',
			'tiff'   => 'image/tiff',
			'tif'    => 'image/tiff',
			'apng'   => 'image/apng',
			'avif'   => 'image/avif',
			'mp3'    => 'audio/mpeg',
			'wav'    => 'audio/wav',
			'aac'    => 'audio/aac',
			'opus'   => 'audio/ogg',
			'oga'    => 'audio/ogg',
			'weba'   => 'audio/webm',
			'midi'   => 'audio/midi',
			'mid'    => 'audio/midi',
			'mp4'    => 'video/mp4',
			'mpeg'   => 'video/mpeg',
			'webm'   => 'video/webm',
			'ogv'    => 'video/ogg',
			'avi'    => 'video/x-msvideo',
			'mov'    => 'video/quicktime',
			'mkv'    => 'video/x-matroska',
			'flv'    => 'video/x-flv',
			'3gp'    => 'video/3gpp',
			'3g2'    => 'video/3gpp2',
			'zip'    => 'application/zip',
			'tar'    => 'application/x-tar',
			'gz'     => 'application/gzip',
			'bz2'    => 'application/x-bzip2',
			'rar'    => 'application/vnd.rar',
			'7z'     => 'application/x-7z-compressed',
			'ttf'    => 'font/ttf',
			'otf'    => 'font/otf',
			'woff'   => 'font/woff',
			'woff2'  => 'font/woff2',
			'eot'    => 'application/vnd.ms-fontobject',
		);
	}

	/**
	 * Add selected types. Never remove a type WordPress already allows.
	 *
	 * @param array<string, string> $mimes Upload mime map.
	 * @return array<string, string>
	 */
	public function filter_upload_mimes( $mimes ) {
		if ( ! is_array( $mimes ) ) {
			$mimes = array();
		}
		$supported = $this->supported_mime_types();
		foreach ( $this->allowed_extensions() as $extension ) {
			if ( isset( $supported[ $extension ] ) ) {
				$mimes[ $extension ] = $supported[ $extension ];
			}
		}
		return $mimes;
	}
}
