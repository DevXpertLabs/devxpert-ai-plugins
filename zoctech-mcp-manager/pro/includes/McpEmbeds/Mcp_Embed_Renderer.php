<?php
/**
 * Front-end renderer for the MCP embed: the `[zoctech_mcp_embed]` shortcode
 * and the `zoctech-pro/mcp-embed` block.
 *
 * Publishes mcp-manager's connection-method DTOs on public pages so teammates
 * and members can connect an AI client without being handed wp-admin access.
 * Both surfaces run the same gate cascade and the same markup builder, so they
 * cannot drift:
 *
 *   1. licence + host availability (see `Mcp_Embeds::is_enabled()`)
 *   2. server slug resolves to a real server
 *   3. mcp-manager's Access Control allows the current user
 *   4. per-DTO: master toggle ON and that DTO enabled for the server
 *
 * Any miss returns an empty string — never an upsell in page output. That keeps
 * an unlicensed or misconfigured site rendering nothing rather than leaking a
 * marketing message into someone's published page.
 *
 * ## Escaping
 *
 * Host DTO strings (`name`, `description`, `icon`) are NOT pre-escaped by the
 * registry that produces them, so this class escapes at the render boundary.
 * Anything subscribing to `zoctech_mcp_embed_render_html` inherits that
 * responsibility for whatever content it adds.
 *
 * `final` on purpose: extend through the
 * `zoctech_mcp_embed_render_html` filter, not by subclassing.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\McpEmbeds
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\McpEmbeds;

use Zoctech_Pro\Includes\McpEmbeds\Transports\Abstract_Embed_Transport;

defined( 'ABSPATH' ) || exit;

final class Mcp_Embed_Renderer {

	/**
	 * The shortcode tag. Frozen public string, identical to the one
	 * zoctech-mcp-manager registered, so content already published keeps
	 * working once this plugin is active.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SHORTCODE_TAG = 'zoctech_mcp_embed';

	/**
	 * Block name. Namespaced to this plugin because the block is new here —
	 * mcp-manager never shipped one despite its docblocks saying otherwise.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const BLOCK_NAME = 'zoctech-pro/mcp-embed';

	/**
	 * Filter applied to the assembled HTML. Frozen public string, shared with
	 * zoctech-mcp-manager so existing subscribers keep working.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const RENDER_FILTER = 'zoctech_mcp_embed_render_html';

	/**
	 * Singleton instance.
	 *
	 * @since 0.11.0
	 * @var   self|null
	 */
	protected static ?self $_instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 0.11.0
	 */
	public static function instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Singleton.
	 *
	 * @since 0.11.0
	 */
	private function __construct() {
	}

	/**
	 * Register the shortcode.
	 *
	 * Wired on `init` at priority 20 by `Main::define_public_hooks()`. The
	 * priority is load-bearing while zoctech-mcp-manager still registers the
	 * same tag: `add_shortcode()` overwrites, and the winner would otherwise
	 * be decided by alphabetical plugin load order. 20 makes this copy win
	 * deterministically.
	 *
	 * @since 0.11.0
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render_shortcode' ) );
	}

	/**
	 * Register the block.
	 *
	 * Server-rendered via `render_callback` rather than save-serialized, so
	 * the licence gate and Access Control are evaluated on every request
	 * instead of being baked into post content when the editor saved it.
	 *
	 * Points at the BUILT directory: `wp-scripts` copies `block.json` next to
	 * the compiled `index.js` and emits the matching `index.asset.php`, so
	 * `register_block_type()` picks up the script handle and its dependency
	 * list from there. Registering from `src/` would find the metadata but
	 * resolve `file:./index.js` to an unbuilt file.
	 *
	 * @since 0.11.0
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$metadata = ZOCTECH_PRO_PLUGIN_PATH . 'build/blocks/mcp-embed';
		if ( ! file_exists( $metadata . '/block.json' ) ) {
			return;
		}

		register_block_type(
			$metadata,
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed>|string $atts_raw Shortcode attributes.
	 * @return string Rendered HTML, or an empty string on any gate miss.
	 */
	public function render_shortcode( $atts_raw ): string {
		$atts = shortcode_atts(
			array(
				'server'   => '',
				'category' => '',
				'slug'     => '',
			),
			is_array( $atts_raw ) ? $atts_raw : array(),
			self::SHORTCODE_TAG
		);

		return $this->render( $atts );
	}

	/**
	 * Block render callback.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string Rendered HTML, or an empty string on any gate miss.
	 */
	public function render_block( $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();

		$atts = array(
			'server'   => (string) ( $attributes['server'] ?? '' ),
			'category' => (string) ( $attributes['category'] ?? '' ),
			'slug'     => (string) ( $attributes['slug'] ?? '' ),
		);

		$html = $this->render( $atts );
		if ( '' === $html ) {
			return '';
		}

		$wrapper = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes()
			: '';

		return '' === $wrapper ? $html : '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * The shared gate cascade and render, used by both surfaces.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $atts Raw attributes with `server`, `category`, `slug`.
	 * @return string
	 */
	private function render( array $atts ): string {
		// Gate 0 — licence, host dependency and the site-wide toggle.
		if ( ! Mcp_Embeds::is_enabled() ) {
			return '';
		}

		$server_slug = sanitize_text_field( (string) ( $atts['server'] ?? '' ) );
		$category    = sanitize_text_field( (string) ( $atts['category'] ?? '' ) );
		$dto_slug    = sanitize_text_field( (string) ( $atts['slug'] ?? '' ) );

		if ( '' === $server_slug || '' === $category ) {
			return '';
		}

		// Gate 1 — resolve the server.
		$server_id = Dto_Source::server_id_for_slug( $server_slug );
		if ( $server_id <= 0 ) {
			return '';
		}

		// Gate 2 — the visitor must be signed in, AND Access Control must allow
		// them. Both halves are load-bearing.
		//
		// The host's `user_has_server_access()` returns TRUE for user id 0 by
		// contract — "no context to evaluate; defer to downstream gates". On the
		// MCP connection path there IS a downstream gate: the application
		// password or the OAuth exchange. An embed on a public page has none, so
		// handing 0 straight to that API meant an anonymous visitor saw the guide
		// no matter what Access Control said. Measured on a dev site: user 0 was
		// granted access to every server tested.
		//
		// This is also the gate the host's own embed renderer never ran at all —
		// it probed a global class name that does not exist. Between the two, an
		// embed has never actually been access-controlled before now.
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return '';
		}
		if ( ! Dto_Source::user_has_server_access( $user_id, $server_id ) ) {
			return '';
		}

		// Gate 3 — resolve the DTOs: one when `slug` is given, else the whole
		// category.
		if ( '' !== $dto_slug ) {
			$single = Dto_Source::find( $category, $dto_slug );
			if ( null === $single ) {
				return '';
			}
			$dtos = array( $single );
		} else {
			$dtos = Dto_Source::for_category( $category );
			if ( empty( $dtos ) ) {
				return '';
			}
		}

		// Gate 4 — per-DTO: the master toggle lives inside
		// `is_enabled_for_server()`, then the specific DTO's own state. A DTO
		// that is off is dropped silently; all of them off renders nothing.
		$enabled = array();
		foreach ( $dtos as $dto ) {
			if ( ! is_array( $dto ) || empty( $dto['slug'] ) ) {
				continue;
			}
			if ( Abstract_Embed_Transport::is_enabled_for_server( $server_id, $category, (string) $dto['slug'] ) ) {
				$enabled[] = $dto;
			}
		}

		if ( empty( $enabled ) ) {
			return '';
		}

		$html = $this->render_dtos( $enabled );

		/**
		 * Filter the assembled embed HTML.
		 *
		 * Subscribers may wrap, decorate or replace the markup, and inherit the
		 * escaping responsibility for anything dynamic they add.
		 *
		 * @since 0.11.0
		 *
		 * @param string               $html      Assembled HTML.
		 * @param array<string, mixed> $atts      Normalized attributes.
		 * @param int                  $server_id Resolved server primary key.
		 */
		return (string) apply_filters( self::RENDER_FILTER, $html, $atts, $server_id );
	}

	/**
	 * Build the markup for a list of DTOs, escaping at the boundary.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $dtos DTO list.
	 * @return string
	 */
	private function render_dtos( array $dtos ): string {
		$out  = '<div class="zoctech-mcp-embed">';
		$out .= '<ul class="zoctech-mcp-embed__list">';

		foreach ( $dtos as $dto ) {
			if ( ! is_array( $dto ) || ! isset( $dto['slug'], $dto['name'] ) ) {
				continue; // Defensive: the host validates DTO shape, but skip anything malformed.
			}

			$slug        = is_string( $dto['slug'] ) ? $dto['slug'] : '';
			$name        = is_string( $dto['name'] ) ? $dto['name'] : '';
			$description = isset( $dto['description'] ) && is_string( $dto['description'] ) ? $dto['description'] : '';
			$icon        = isset( $dto['icon'] ) && is_string( $dto['icon'] ) ? $dto['icon'] : '';

			$out .= '<li class="zoctech-mcp-embed__item" data-slug="' . esc_attr( $slug ) . '">';

			if ( '' !== $icon ) {
				// An icon is either an emoji or a URL, depending on the category.
				if ( false !== filter_var( $icon, FILTER_VALIDATE_URL ) ) {
					$out .= '<img class="zoctech-mcp-embed__icon" src="' . esc_url( $icon ) . '" alt="" />';
				} else {
					$out .= '<span class="zoctech-mcp-embed__icon" aria-hidden="true">' . esc_html( $icon ) . '</span>';
				}
			}

			$out .= '<span class="zoctech-mcp-embed__name">' . esc_html( $name ) . '</span>';

			if ( '' !== $description ) {
				$out .= '<span class="zoctech-mcp-embed__description">' . esc_html( $description ) . '</span>';
			}

			$out .= '</li>';
		}

		$out .= '</ul>';
		$out .= '</div>';

		return $out;
	}
}
