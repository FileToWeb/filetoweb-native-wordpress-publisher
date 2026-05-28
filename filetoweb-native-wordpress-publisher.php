<?php
/**
 * Plugin Name:       FileToWeb Native WordPress Publisher
 * Description:       Creates reviewed native WordPress/SiteOrigin pages from ready FileToWeb document conversions.
 * Version:           0.1.4
 * Author:            FileToWeb
 * License:           GPL-2.0-or-later
 * Text Domain:       filetoweb-native-wordpress-publisher
 *
 * @package FileToWeb\NativePublisher
 */

namespace FileToWeb\NativePublisher;

use FileToWeb\Integration\Document_State;
use FileToWeb\Integration\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const META_NATIVE_EXPORT_ID        = '_filetoweb_native_export_id';
const META_NATIVE_LAYOUT_KEY       = '_filetoweb_native_layout_key';
const META_NATIVE_CONFIDENCE       = '_filetoweb_native_confidence';
const META_NATIVE_PAGE_ID          = '_filetoweb_native_page_id';
const META_NATIVE_APPROVED         = '_filetoweb_native_approved';
const META_NATIVE_SOURCE_FP        = '_filetoweb_native_source_fingerprint';
const META_NATIVE_WARNINGS         = '_filetoweb_native_warnings';
const META_NATIVE_LAST_ERROR       = '_filetoweb_native_last_error';
const META_NATIVE_LAST_GENERATED   = '_filetoweb_native_last_generated_at';
const META_NATIVE_GENERATED_SOURCE = '_filetoweb_native_source_post_id';

/**
 * Register hooks.
 */
function init() {
	add_action( 'add_meta_boxes', __NAMESPACE__ . '\\register_meta_boxes' );
	add_action( 'admin_post_filetoweb_native_generate', __NAMESPACE__ . '\\handle_generate' );
	add_action( 'admin_post_filetoweb_native_approve', __NAMESPACE__ . '\\handle_approval' );
	add_action( 'admin_notices', __NAMESPACE__ . '\\render_admin_notice' );
	add_filter( 'filetoweb_integration_ready_replacement_url', __NAMESPACE__ . '\\approved_native_replacement_url', 10, 4 );
	add_filter( 'wp_get_attachment_url', __NAMESPACE__ . '\\filter_attachment_url', 99, 2 );
	add_filter( 'get_post_metadata', __NAMESPACE__ . '\\filter_document_meta', 99, 4 );
	add_filter( 'the_content', __NAMESPACE__ . '\\rewrite_ready_links_to_native_pages', 99 );
	add_filter( 'widget_text', __NAMESPACE__ . '\\rewrite_ready_links_to_native_pages', 99 );
	add_filter( 'widget_text_content', __NAMESPACE__ . '\\rewrite_ready_links_to_native_pages', 99 );
	add_action( 'filetoweb_integration_after_sync_post', __NAMESPACE__ . '\\maybe_auto_generate_from_filetoweb_state', 10, 3 );
	add_action( 'filetoweb_integration_after_poll_post', __NAMESPACE__ . '\\maybe_auto_generate_from_filetoweb_state', 10, 2 );
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\init' );

/**
 * Return native layout options.
 *
 * @return array
 */
function layout_options() {
	$options = array(
		''                       => __( 'AI chooses best fit', 'filetoweb-native-wordpress-publisher' ),
		'action'                 => __( 'Action', 'filetoweb-native-wordpress-publisher' ),
		'major_project'          => __( 'Major project', 'filetoweb-native-wordpress-publisher' ),
		'minor_project'          => __( 'Minor project', 'filetoweb-native-wordpress-publisher' ),
		'department'             => __( 'Department', 'filetoweb-native-wordpress-publisher' ),
		'committee'              => __( 'Committee', 'filetoweb-native-wordpress-publisher' ),
		'topic'                  => __( 'Topic', 'filetoweb-native-wordpress-publisher' ),
		'initiative'             => __( 'Initiative', 'filetoweb-native-wordpress-publisher' ),
		'business_license'       => __( 'Business license', 'filetoweb-native-wordpress-publisher' ),
		'streets_transportation' => __( 'Streets and transportation', 'filetoweb-native-wordpress-publisher' ),
		'document_fallback'      => __( 'Accessible document fallback', 'filetoweb-native-wordpress-publisher' ),
	);

	return apply_filters( 'filetoweb_native_layout_options', $options );
}

/**
 * Is the FileToWeb Integration plugin available?
 *
 * @return bool
 */
function has_filetoweb_integration() {
	return class_exists( Document_State::class ) && class_exists( Settings::class );
}

/**
 * Register the native publisher panel.
 */
function register_meta_boxes() {
	add_meta_box(
		'filetoweb-native-wordpress-publisher',
		__( 'Native WordPress page', 'filetoweb-native-wordpress-publisher' ),
		__NAMESPACE__ . '\\render_meta_box',
		array( 'attachment', 'document' ),
		'side',
		'default'
	);
}

/**
 * Render the native publisher panel.
 *
 * @param \WP_Post $post Post.
 */
function render_meta_box( $post ) {
	if ( ! has_filetoweb_integration() ) {
		echo '<p>' . esc_html__( 'FileToWeb Integration must be active first.', 'filetoweb-native-wordpress-publisher' ) . '</p>';
		return;
	}

	$status      = get_post_meta( $post->ID, Document_State::META_STATUS, true );
	$document_id = get_post_meta( $post->ID, Document_State::META_DOCUMENT_ID, true );
	$page_id     = absint( get_post_meta( $post->ID, META_NATIVE_PAGE_ID, true ) );
	$layout_key  = sanitize_key( get_post_meta( $post->ID, META_NATIVE_LAYOUT_KEY, true ) );
	$approved    = is_native_approved( $post->ID );
	$warnings    = decode_json_array( get_post_meta( $post->ID, META_NATIVE_WARNINGS, true ) );
	$last_error  = get_post_meta( $post->ID, META_NATIVE_LAST_ERROR, true );
	$last_generated = get_post_meta( $post->ID, META_NATIVE_LAST_GENERATED, true );

	echo '<p><strong>' . esc_html__( 'FileToWeb status:', 'filetoweb-native-wordpress-publisher' ) . '</strong> ' . esc_html( $status ? $status : __( 'Not synced', 'filetoweb-native-wordpress-publisher' ) ) . '</p>';

	if ( $document_id ) {
		echo '<p><strong>' . esc_html__( 'FileToWeb document:', 'filetoweb-native-wordpress-publisher' ) . '</strong><br><code>' . esc_html( $document_id ) . '</code></p>';
	}

	if ( $page_id && get_post( $page_id ) ) {
		$edit_link = get_edit_post_link( $page_id );
		$view_link = get_permalink( $page_id );

		echo '<p><strong>' . esc_html__( 'Generated page:', 'filetoweb-native-wordpress-publisher' ) . '</strong><br>';

		if ( $edit_link ) {
			echo '<a href="' . esc_url( $edit_link ) . '">' . esc_html( get_the_title( $page_id ) ) . '</a>';
		} else {
			echo esc_html( get_the_title( $page_id ) );
		}

		if ( $view_link ) {
			echo '<br><a href="' . esc_url( $view_link ) . '" target="_blank" rel="noopener">' . esc_html__( 'View page', 'filetoweb-native-wordpress-publisher' ) . '</a>';
		}

		echo '</p>';
	}

	if ( $layout_key ) {
		echo '<p><strong>' . esc_html__( 'Selected layout:', 'filetoweb-native-wordpress-publisher' ) . '</strong> ' . esc_html( layout_options()[ $layout_key ] ?? $layout_key ) . '</p>';
	}

	if ( $last_generated ) {
		echo '<p><strong>' . esc_html__( 'Last updated from FileToWeb:', 'filetoweb-native-wordpress-publisher' ) . '</strong><br>' . esc_html( get_date_from_gmt( $last_generated, 'Y-m-d H:i:s' ) ) . '</p>';
	}

	if ( is_array( $warnings ) && $warnings ) {
		echo '<p><strong>' . esc_html__( 'Warnings:', 'filetoweb-native-wordpress-publisher' ) . '</strong></p><ul>';
		foreach ( array_slice( $warnings, 0, 5 ) as $warning ) {
			echo '<li>' . esc_html( (string) $warning ) . '</li>';
		}
		echo '</ul>';
	}

	if ( $last_error ) {
		echo '<p style="color:#b32d2e;"><strong>' . esc_html__( 'Last error:', 'filetoweb-native-wordpress-publisher' ) . '</strong> ' . esc_html( $last_error ) . '</p>';
	}

	render_generate_form( $post, 'ready' === $status && $document_id, $page_id );
	render_approval_form( $post, $page_id, $approved );
}

/**
 * Render generate form.
 *
 * @param \WP_Post $post Post.
 * @param bool     $enabled Enabled.
 * @param int      $page_id Existing generated page ID.
 */
function render_generate_form( $post, $enabled, $page_id ) {
	$has_page = $page_id && get_post( $page_id );
	$label    = $has_page ? __( 'Sync from FileToWeb', 'filetoweb-native-wordpress-publisher' ) : __( 'Generate native page', 'filetoweb-native-wordpress-publisher' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 12px;">
		<input type="hidden" name="action" value="filetoweb_native_generate" />
		<input type="hidden" name="post_id" value="<?php echo esc_attr( $post->ID ); ?>" />
		<?php wp_nonce_field( 'filetoweb_native_generate_' . $post->ID ); ?>
		<p>
			<label for="filetoweb-native-layout-<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Layout', 'filetoweb-native-wordpress-publisher' ); ?></label>
			<select id="filetoweb-native-layout-<?php echo esc_attr( $post->ID ); ?>" name="layout_key" class="widefat">
				<?php
				$current = sanitize_key( get_post_meta( $post->ID, META_NATIVE_LAYOUT_KEY, true ) );
				foreach ( layout_options() as $value => $option_label ) {
					echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $option_label ) . '</option>';
				}
				?>
			</select>
		</p>
		<?php if ( $has_page ) : ?>
			<p class="description"><?php esc_html_e( 'Updates this WordPress page with the latest published FileToWeb edits. WordPress keeps previous versions in revision history.', 'filetoweb-native-wordpress-publisher' ); ?></p>
		<?php endif; ?>
		<?php submit_button( $label, 'secondary', 'submit', false, $enabled ? array() : array( 'disabled' => 'disabled' ) ); ?>
	</form>
	<?php
}

/**
 * Render approval form.
 *
 * @param \WP_Post $post Post.
 * @param int      $page_id Generated page ID.
 * @param bool     $approved Approved.
 */
function render_approval_form( $post, $page_id, $approved ) {
	if ( ! $page_id || ! get_post( $page_id ) ) {
		return;
	}

	$page_status = get_post_status( $page_id );
	$can_approve = 'publish' === $page_status;
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 12px;">
		<input type="hidden" name="action" value="filetoweb_native_approve" />
		<input type="hidden" name="post_id" value="<?php echo esc_attr( $post->ID ); ?>" />
		<input type="hidden" name="approved" value="<?php echo $approved ? '0' : '1'; ?>" />
		<?php wp_nonce_field( 'filetoweb_native_approve_' . $post->ID ); ?>
		<p>
			<strong><?php esc_html_e( 'Public replacement:', 'filetoweb-native-wordpress-publisher' ); ?></strong>
			<?php echo $approved ? esc_html__( 'Approved', 'filetoweb-native-wordpress-publisher' ) : esc_html__( 'Not approved', 'filetoweb-native-wordpress-publisher' ); ?>
		</p>
		<?php
		submit_button(
			$approved ? __( 'Stop using native page', 'filetoweb-native-wordpress-publisher' ) : __( 'Use native page instead of PDF', 'filetoweb-native-wordpress-publisher' ),
			$approved ? 'secondary' : 'primary',
			'submit',
			false,
			$can_approve ? array() : array( 'disabled' => 'disabled' )
		);
		?>
		<?php if ( ! $can_approve ) : ?>
			<p class="description"><?php esc_html_e( 'Publish the generated page before approving replacement.', 'filetoweb-native-wordpress-publisher' ); ?></p>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * Handle native page generation.
 */
function handle_generate() {
	$post_id = request_post_id();
	require_admin_post_access( $post_id, 'filetoweb_native_generate_' . $post_id );

	$raw_layout = isset( $_POST['layout_key'] ) ? wp_unslash( $_POST['layout_key'] ) : '';
	$layout_key = is_scalar( $raw_layout ) ? sanitize_key( $raw_layout ) : '';

	if ( $layout_key && ! array_key_exists( $layout_key, layout_options() ) ) {
		redirect_with_message( $post_id, 'invalid_layout' );
	}

	try {
		$existing_page_id   = absint( get_post_meta( $post_id, META_NATIVE_PAGE_ID, true ) );
		$existing_export_id = get_post_meta( $post_id, META_NATIVE_EXPORT_ID, true );
		$export             = request_native_export( $post_id, $layout_key );
		$export_id          = sanitize_text_field( array_value( $export, 'id', '' ) );

		if ( $existing_page_id && $existing_export_id && $export_id && $existing_export_id === $export_id ) {
			delete_post_meta( $post_id, META_NATIVE_LAST_ERROR );
			redirect_with_message( $post_id, 'already_current' );
		}

		$page_id = create_or_update_native_page( $post_id, $export );
		write_native_state( $post_id, $page_id, $export );
		delete_post_meta( $post_id, META_NATIVE_LAST_ERROR );
		redirect_with_message( $post_id, $existing_page_id ? 'updated' : 'generated' );
	} catch ( \Throwable $error ) {
		update_post_meta( $post_id, META_NATIVE_LAST_ERROR, sanitize_text_field( $error->getMessage() ) );
		redirect_with_message( $post_id, 'generate_failed' );
	}
}

/**
 * Auto-create a reviewable draft when FileToWeb reports a source as ready.
 *
 * @param int   $post_id Source post ID.
 * @param mixed $arg2 Source array or document payload.
 * @param mixed $arg3 Document payload when called after sync.
 */
function maybe_auto_generate_from_filetoweb_state( $post_id, $arg2 = null, $arg3 = null ) {
	$document = is_array( $arg3 ) ? $arg3 : ( is_array( $arg2 ) ? $arg2 : array() );
	$status   = isset( $document['status'] ) ? sanitize_key( $document['status'] ) : get_post_meta( $post_id, Document_State::META_STATUS, true );

	if ( 'ready' !== $status ) {
		return;
	}

	maybe_auto_generate_ready_page( $post_id );
}

/**
 * Generate a native draft once per ready source unless one already exists.
 *
 * @param int $post_id Source post ID.
 */
function maybe_auto_generate_ready_page( $post_id ) {
	$post_id = absint( $post_id );

	if ( ! $post_id || ! has_filetoweb_integration() || ! Settings::configured() ) {
		return;
	}

	if ( ! apply_filters( 'filetoweb_native_auto_generate_ready_page', true, $post_id ) ) {
		return;
	}

	if ( get_post_meta( $post_id, META_NATIVE_PAGE_ID, true ) ) {
		return;
	}

	if ( 'ready' !== get_post_meta( $post_id, Document_State::META_STATUS, true ) || ! get_post_meta( $post_id, Document_State::META_DOCUMENT_ID, true ) ) {
		return;
	}

	$lock_key = 'filetoweb_native_auto_generate_' . $post_id;

	if ( get_transient( $lock_key ) ) {
		return;
	}

	set_transient( $lock_key, '1', 10 * MINUTE_IN_SECONDS );

	try {
		$export  = request_native_export( $post_id, '' );
		$page_id = create_or_update_native_page( $post_id, $export );
		write_native_state( $post_id, $page_id, $export );
		delete_post_meta( $post_id, META_NATIVE_LAST_ERROR );
	} catch ( \Throwable $error ) {
		update_post_meta( $post_id, META_NATIVE_LAST_ERROR, sanitize_text_field( $error->getMessage() ) );
	}

	delete_transient( $lock_key );
}

/**
 * Handle approval changes.
 */
function handle_approval() {
	$post_id = request_post_id();
	require_admin_post_access( $post_id, 'filetoweb_native_approve_' . $post_id );

	$page_id  = absint( get_post_meta( $post_id, META_NATIVE_PAGE_ID, true ) );
	$raw_approved = isset( $_POST['approved'] ) ? wp_unslash( $_POST['approved'] ) : '';
	$approved     = is_scalar( $raw_approved ) && '1' === (string) $raw_approved;

	if ( $approved && ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) ) {
		redirect_with_message( $post_id, 'publish_required' );
	}

	update_post_meta( $post_id, META_NATIVE_APPROVED, $approved ? '1' : '0' );
	redirect_with_message( $post_id, $approved ? 'approved' : 'unapproved' );
}

/**
 * Return source post ID from request.
 *
 * @return int
 */
function request_post_id() {
	$post_id = isset( $_POST['post_id'] ) ? wp_unslash( $_POST['post_id'] ) : 0;

	return is_scalar( $post_id ) ? absint( $post_id ) : 0;
}

/**
 * Require admin capability and nonce.
 *
 * @param int    $post_id Post ID.
 * @param string $nonce_action Nonce action.
 */
function require_admin_post_access( $post_id, $nonce_action ) {
	$capability = apply_filters( 'filetoweb_native_manage_capability', 'manage_options', $post_id );
	$capability = is_string( $capability ) && $capability ? $capability : 'manage_options';

	if ( ! $post_id || ! current_user_can( $capability ) || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'You do not have permission to manage native FileToWeb pages.', 'filetoweb-native-wordpress-publisher' ), 403 );
	}

	check_admin_referer( $nonce_action );
}

/**
 * Request a native export from FileToWeb.
 *
 * @param int    $post_id Source post ID.
 * @param string $layout_key Optional layout override.
 * @return array
 */
function request_native_export( $post_id, $layout_key ) {
	if ( ! has_filetoweb_integration() || ! Settings::configured() ) {
		throw new \RuntimeException( 'FileToWeb Integration is not configured.' );
	}

	$status = get_post_meta( $post_id, Document_State::META_STATUS, true );

	if ( 'ready' !== $status ) {
		throw new \RuntimeException( 'FileToWeb document is not ready yet.' );
	}

	$document_id = get_post_meta( $post_id, Document_State::META_DOCUMENT_ID, true );

	if ( ! $document_id ) {
		throw new \RuntimeException( 'FileToWeb document ID is missing.' );
	}

	$body = array(
		'target'         => 'wordpress_siteorigin',
		'layout_catalog' => apply_filters( 'filetoweb_native_layout_catalog', 'deptofcivicthings_v1', $post_id ),
	);

	if ( $layout_key ) {
		$body['layout_key'] = $layout_key;
	}

	$response = wp_remote_post(
		trailingslashit( Settings::api_base_url() ) . 'v1/documents/' . rawurlencode( $document_id ) . '/native-exports',
		array(
			'timeout'            => 180,
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
			'headers'            => array(
				'Authorization' => 'Bearer ' . Settings::api_key(),
				'Content-Type'  => 'application/json',
			),
			'body'               => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		throw new \RuntimeException( $response->get_error_message() );
	}

	$code = wp_remote_retrieve_response_code( $response );
	$raw  = wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );

	if ( $code < 200 || $code >= 300 ) {
		$message = is_array( $data ) && ! empty( $data['error']['message'] ) ? $data['error']['message'] : 'Native export request failed.';
		throw new \RuntimeException( sanitize_text_field( $message ) );
	}

	if ( ! is_array( $data ) || empty( $data['native_export'] ) || ! is_array( $data['native_export'] ) ) {
		throw new \RuntimeException( 'Native export response was malformed.' );
	}

	return $data['native_export'];
}

/**
 * Create or update the editable native WordPress page.
 *
 * @param int   $source_post_id Source post ID.
 * @param array $export Native export.
 * @return int
 */
function create_or_update_native_page( $source_post_id, $export ) {
	$page_id = absint( get_post_meta( $source_post_id, META_NATIVE_PAGE_ID, true ) );
	$title   = sanitize_text_field( array_value( $export, 'title', get_the_title( $source_post_id ) ) );
	$postarr = array(
		'post_type'    => 'page',
		'post_title'   => $title ? $title : __( 'Native FileToWeb page', 'filetoweb-native-wordpress-publisher' ),
		'post_author'  => absint( get_post_field( 'post_author', $source_post_id ) ),
	);

	if ( $page_id && get_post( $page_id ) ) {
		$postarr['ID'] = $page_id;
		$result = wp_update_post( wp_slash( $postarr ), true );
	} else {
		$postarr['post_status'] = 'draft';
		$result = wp_insert_post( wp_slash( $postarr ), true );
	}

	if ( is_wp_error( $result ) ) {
		throw new \RuntimeException( $result->get_error_message() );
	}

	$page_id = absint( $result );
	$export  = import_export_assets( $export, $page_id );
	$content = build_fallback_content( $export );

	$content_result = wp_update_post(
		wp_slash(
			array(
				'ID'           => $page_id,
				'post_content' => $content,
			)
		),
		true
	);

	if ( is_wp_error( $content_result ) ) {
		throw new \RuntimeException( $content_result->get_error_message() );
	}

	$panels_data = build_siteorigin_panels_data( $export );

	update_post_meta( $page_id, 'panels_data', $panels_data );
	update_post_meta( $page_id, '_panels_data', $panels_data );
	update_post_meta( $page_id, META_NATIVE_GENERATED_SOURCE, $source_post_id );

	return $page_id;
}

/**
 * Import remote section image assets into the WordPress media library.
 *
 * @param array $export Native export.
 * @param int   $page_id Generated page ID.
 * @return array
 */
function import_export_assets( $export, $page_id ) {
	if ( ! is_array( $export ) || empty( $export['sections'] ) || ! is_array( $export['sections'] ) ) {
		return $export;
	}

	foreach ( $export['sections'] as $index => $section ) {
		if ( ! is_array( $section ) || empty( $section['html'] ) || ! is_string( $section['html'] ) ) {
			continue;
		}

		$export['sections'][ $index ]['html'] = import_remote_images_in_html( $section['html'], $page_id );
	}

	return $export;
}

/**
 * Replace remote image URLs in HTML with imported WordPress media URLs when possible.
 *
 * @param string $html HTML.
 * @param int    $page_id Generated page ID.
 * @return string
 */
function import_remote_images_in_html( $html, $page_id ) {
	if ( false === stripos( $html, '<img' ) || false === stripos( $html, 'src=' ) ) {
		return $html;
	}

	return preg_replace_callback(
		'~(<img\b[^>]*\bsrc=(["\']))(https?://[^"\']+)(\2[^>]*>)~i',
		function ( $matches ) use ( $page_id ) {
			$local_url = import_remote_image_url( html_entity_decode( $matches[3], ENT_QUOTES, 'UTF-8' ), $page_id );

			return $matches[1] . esc_url( $local_url ? $local_url : $matches[3] ) . $matches[4];
		},
		$html
	);
}

/**
 * Import one remote image URL into WordPress media.
 *
 * @param string $url Remote image URL.
 * @param int    $page_id Generated page ID.
 * @return string
 */
function import_remote_image_url( $url, $page_id ) {
	static $cache = array();

	$url = esc_url_raw( $url );

	if ( ! $url || ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) ) {
		return '';
	}

	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}

	if ( ! function_exists( 'media_sideload_image' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$attachment_id = media_sideload_image( $url, $page_id, null, 'id' );

	if ( is_wp_error( $attachment_id ) ) {
		$cache[ $url ] = '';
		return '';
	}

	$local_url      = wp_get_attachment_url( $attachment_id );
	$cache[ $url ] = $local_url ? $local_url : '';

	return $cache[ $url ];
}

/**
 * Build front-end fallback content in case SiteOrigin is unavailable.
 *
 * @param array $export Native export.
 * @return string
 */
function build_fallback_content( $export ) {
	$parts = array();

	foreach ( export_sections( $export ) as $section ) {
		$title = sanitize_text_field( array_value( $section, 'title', '' ) );
		$html  = wp_kses_post( array_value( $section, 'html', '' ) );

		if ( $title ) {
			$parts[] = '<h2>' . esc_html( $title ) . '</h2>';
		}

		if ( $html ) {
			$parts[] = $html;
		}
	}

	return implode( "\n\n", $parts );
}

/**
 * Build SiteOrigin Page Builder panel data.
 *
 * @param array $export Native export.
 * @return array
 */
function build_siteorigin_panels_data( $export ) {
	$widgets = array();

	foreach ( export_sections( $export ) as $index => $section ) {
		$widgets[] = array(
			'title'       => sanitize_text_field( array_value( $section, 'title', '' ) ),
			'text'        => wp_kses_post( array_value( $section, 'html', '' ) ),
			'filter'      => true,
			'panels_info' => array(
				'class'     => 'SiteOrigin_Widget_Editor_Widget',
				'raw'       => false,
				'grid'      => 0,
				'cell'      => 0,
				'id'        => $index,
				'style'     => array(),
				'widget_id' => 'filetoweb-native-editor-' . $index,
			),
		);
	}

	return array(
		'widgets'    => $widgets,
		'grids'      => array(
			array(
				'cells' => 1,
				'style' => array(),
			),
		),
		'grid_cells' => array(
			array(
				'grid'   => 0,
				'index'  => 0,
				'weight' => 1,
				'style'  => array(),
			),
		),
	);
}

/**
 * Persist native export state on the source post.
 *
 * @param int   $post_id Source post ID.
 * @param int   $page_id Generated page ID.
 * @param array $export Native export.
 */
function write_native_state( $post_id, $page_id, $export ) {
	$new_fingerprint = array_value( array_value( $export, 'source', array() ), 'fingerprint', '' );
	$old_fingerprint = get_post_meta( $post_id, META_NATIVE_SOURCE_FP, true );

	update_post_meta( $post_id, META_NATIVE_PAGE_ID, absint( $page_id ) );
	update_post_meta( $post_id, META_NATIVE_EXPORT_ID, sanitize_text_field( array_value( $export, 'id', '' ) ) );
	update_post_meta( $post_id, META_NATIVE_LAYOUT_KEY, sanitize_key( array_value( $export, 'chosen_layout_key', '' ) ) );
	update_post_meta( $post_id, META_NATIVE_CONFIDENCE, sanitize_text_field( array_value( $export, 'confidence', '' ) ) );
	update_post_meta( $post_id, META_NATIVE_SOURCE_FP, sanitize_text_field( $new_fingerprint ) );
	update_post_meta( $post_id, META_NATIVE_WARNINGS, wp_json_encode( array_value( $export, 'warnings', array() ) ) );
	update_post_meta( $post_id, META_NATIVE_LAST_GENERATED, current_time( 'mysql', true ) );

	if ( $old_fingerprint && $new_fingerprint && $old_fingerprint !== $new_fingerprint ) {
		update_post_meta( $post_id, META_NATIVE_APPROVED, '0' );
	}
}

/**
 * Return safe export sections.
 *
 * @param array $export Native export.
 * @return array
 */
function export_sections( $export ) {
	$sections = array_value( $export, 'sections', array() );

	return is_array( $sections ) ? $sections : array();
}

/**
 * Safe array getter.
 *
 * @param mixed  $array Array.
 * @param string $key Key.
 * @param mixed  $default Default.
 * @return mixed
 */
function array_value( $array, $key, $default = '' ) {
	return is_array( $array ) && array_key_exists( $key, $array ) ? $array[ $key ] : $default;
}

/**
 * Decode a JSON array while tolerating already-decoded arrays.
 *
 * @param mixed $value Value.
 * @return array|null
 */
function decode_json_array( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		return null;
	}

	$decoded = json_decode( $value, true );

	return is_array( $decoded ) ? $decoded : null;
}

/**
 * Is native replacement approved for a source post?
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function is_native_approved( $post_id ) {
	return '1' === get_post_meta( $post_id, META_NATIVE_APPROVED, true );
}

/**
 * Replace ready FileToWeb URLs with approved native WordPress pages.
 *
 * @param string $url FileToWeb URL.
 * @param int    $post_id Source post ID.
 * @param string $context Replacement context.
 * @param string $source_url Original source URL.
 * @return string
 */
function approved_native_replacement_url( $url, $post_id, $context, $source_url ) {
	unset( $context, $source_url );

	if ( is_admin() || ! is_native_approved( $post_id ) ) {
		return $url;
	}

	$page_id = absint( get_post_meta( $post_id, META_NATIVE_PAGE_ID, true ) );

	if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
		return $url;
	}

	$permalink = get_permalink( $page_id );

	return $permalink ? $permalink : $url;
}

/**
 * Fallback attachment replacement for older FileToWeb Integration releases.
 *
 * @param string $url Attachment URL.
 * @param int    $attachment_id Attachment ID.
 * @return string
 */
function filter_attachment_url( $url, $attachment_id ) {
	if ( ! is_public_context() ) {
		return $url;
	}

	$native_url = native_page_url_for_source( $attachment_id );

	return $native_url ? $native_url : $url;
}

/**
 * Fallback Proud Document meta replacement for older FileToWeb Integration releases.
 *
 * @param mixed  $value Existing short-circuit value.
 * @param int    $object_id Object ID.
 * @param string $meta_key Meta key.
 * @param bool   $single Single.
 * @return mixed
 */
function filter_document_meta( $value, $object_id, $meta_key, $single ) {
	if ( 'document' !== $meta_key || ! is_public_context() || 'document' !== get_post_type( $object_id ) ) {
		return $value;
	}

	$native_url = native_page_url_for_source( $object_id );

	if ( ! $native_url ) {
		return $value;
	}

	return $single ? $native_url : array( $native_url );
}

/**
 * Rewrite already-rendered FileToWeb/PDF anchors to approved native pages.
 *
 * @param string $content Content.
 * @return string
 */
function rewrite_ready_links_to_native_pages( $content ) {
	if ( ! is_string( $content ) || ! is_public_context() || false === stripos( $content, '<a' ) || false === stripos( $content, 'href=' ) ) {
		return $content;
	}

	$map = native_ready_url_map();

	if ( ! $map ) {
		return $content;
	}

	return preg_replace_callback(
		'~<a\b([^>]*?)\bhref=(["\'])(.*?)\2([^>]*)>~is',
		function ( $matches ) use ( $map ) {
			$key = normalize_url_key( html_entity_decode( $matches[3], ENT_QUOTES, 'UTF-8' ) );

			if ( ! $key || empty( $map[ $key ] ) ) {
				return $matches[0];
			}

			return '<a' . $matches[1] . 'href=' . $matches[2] . esc_url( $map[ $key ] ) . $matches[2] . $matches[4] . '>';
		},
		$content
	);
}

/**
 * Build a map of known source/ready URLs to approved native pages.
 *
 * @return array
 */
function native_ready_url_map() {
	static $map = null;

	if ( null !== $map ) {
		return $map;
	}

	$map = array();

	if ( ! has_filetoweb_integration() ) {
		return $map;
	}

	$posts = get_posts(
		array(
			'post_type'      => array( 'attachment', 'document' ),
			'post_status'    => 'any',
			'posts_per_page' => 1000,
			'fields'         => 'ids',
			'meta_key'       => META_NATIVE_APPROVED,
			'meta_value'     => '1',
		)
	);

	foreach ( $posts as $post_id ) {
		$native_url = native_page_url_for_source( $post_id );

		if ( ! $native_url ) {
			continue;
		}

		$urls = array(
			get_post_meta( $post_id, Document_State::META_HTML_URL, true ),
			get_post_meta( $post_id, Document_State::META_CONTINUOUS_URL, true ),
			get_post_meta( $post_id, Document_State::META_ORIGINAL_URL, true ),
		);

		foreach ( $urls as $url ) {
			$key = normalize_url_key( $url );

			if ( $key ) {
				$map[ $key ] = $native_url;
			}
		}
	}

	return $map;
}

/**
 * Return approved native page URL for a source post.
 *
 * @param int $post_id Source post ID.
 * @return string
 */
function native_page_url_for_source( $post_id ) {
	if ( ! is_native_approved( $post_id ) ) {
		return '';
	}

	$page_id = absint( get_post_meta( $post_id, META_NATIVE_PAGE_ID, true ) );

	if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
		return '';
	}

	$url = get_permalink( $page_id );

	return $url ? $url : '';
}

/**
 * Return whether this request can rewrite public URLs.
 *
 * @return bool
 */
function is_public_context() {
	if ( is_admin() || is_feed() ) {
		return false;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return false;
	}

	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return false;
	}

	return true;
}

/**
 * Normalize a public URL for exact matching.
 *
 * @param string $url URL.
 * @return string
 */
function normalize_url_key( $url ) {
	$url = trim( (string) $url );

	if ( ! $url ) {
		return '';
	}

	$parts = wp_parse_url( $url );

	if ( empty( $parts['host'] ) ) {
		return '';
	}

	$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
	$host   = strtolower( $parts['host'] );
	$path   = isset( $parts['path'] ) ? $parts['path'] : '/';
	$query  = isset( $parts['query'] ) ? '?' . $parts['query'] : '';

	return $scheme . '://' . $host . $path . $query;
}

/**
 * Redirect back to edit screen.
 *
 * @param int    $post_id Post ID.
 * @param string $message Message code.
 */
function redirect_with_message( $post_id, $message ) {
	$url = get_edit_post_link( $post_id, 'raw' );

	if ( ! $url ) {
		$url = admin_url();
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'filetoweb_native_message' => sanitize_key( $message ),
			),
			$url
		)
	);
	exit;
}

/**
 * Render admin action notices.
 */
function render_admin_notice() {
	if ( empty( $_GET['filetoweb_native_message'] ) ) {
		return;
	}

	$code = sanitize_key( wp_unslash( $_GET['filetoweb_native_message'] ) );
	$messages = array(
		'generated'        => array( 'success', __( 'Native WordPress page generated.', 'filetoweb-native-wordpress-publisher' ) ),
		'updated'          => array( 'success', __( 'Native WordPress page updated from the latest FileToWeb version.', 'filetoweb-native-wordpress-publisher' ) ),
		'already_current'  => array( 'success', __( 'Native WordPress page is already current with the latest FileToWeb version.', 'filetoweb-native-wordpress-publisher' ) ),
		'approved'         => array( 'success', __( 'Native WordPress page approved for public replacement.', 'filetoweb-native-wordpress-publisher' ) ),
		'unapproved'       => array( 'success', __( 'Native WordPress page replacement disabled.', 'filetoweb-native-wordpress-publisher' ) ),
		'generate_failed'  => array( 'error', __( 'Native WordPress page generation failed. See the source panel for details.', 'filetoweb-native-wordpress-publisher' ) ),
		'invalid_layout'   => array( 'error', __( 'Invalid native layout selection.', 'filetoweb-native-wordpress-publisher' ) ),
		'publish_required' => array( 'error', __( 'Publish the generated page before approving replacement.', 'filetoweb-native-wordpress-publisher' ) ),
	);

	if ( empty( $messages[ $code ] ) ) {
		return;
	}

	list( $type, $message ) = $messages[ $code ];

	echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}
