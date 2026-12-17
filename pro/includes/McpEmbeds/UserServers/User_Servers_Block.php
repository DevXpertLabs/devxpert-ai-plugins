<?php
/**
 * Front-end renderer for the `[devxpert_mcp_servers]` shortcode.
 *
 * Concrete singleton wrapping {@see Abstract_User_Servers_Renderer} with a
 * default HTML shape and an inline scoped `<style>` block. `final` on purpose:
 * extend the markup through the `devxpert_mcp_servers_shortcode_html` filter,
 * or subclass the abstract base directly and render however you like.
 *
 * Despite the historical class name there is no block here — this registers a
 * shortcode and nothing else, the same as it did in mcp-manager.
 *
 * ## Trust boundary — filter output is not re-sanitized (SEC-002)
 *
 * `devxpert_mcp_servers_shortcode_html` fires on the assembled HTML just
 * before return, and the result is returned verbatim WITHOUT re-escaping.
 * Listeners are trusted at that boundary; a malicious or buggy one can
 * introduce XSS. This is WordPress's standard filter idiom and matches the
 * embed renderer's `devxpert_mcp_embed_render_html`. Operators who install
 * untrusted plugins hooking it accept the same risk they accept anywhere else
 * in the filter ecosystem.
 *
 * @package      Devxpert_Pro
 * @subpackage   Includes\McpEmbeds\UserServers
 * @since        0.11.0
 * @experimental May change without notice before 1.0.0.
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\McpEmbeds\UserServers;

use Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds;

defined( 'ABSPATH' ) || exit;

final class User_Servers_Block extends Abstract_User_Servers_Renderer {

	/**
	 * The shortcode tag.
	 *
	 * Frozen public string. It appears in post content on live sites — renaming
	 * it turns every existing `[devxpert_mcp_servers]` into visible literal
	 * text on the page, with no error and nothing to migrate. Byte-identical to
	 * the tag mcp-manager registered before this code moved here.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SHORTCODE_TAG = 'devxpert_mcp_servers';

	/**
	 * Filter fired on the final assembled HTML.
	 *
	 * Frozen public string, for the same reason as
	 * {@see Abstract_User_Servers_Renderer::SERVERS_FILTER} — existing
	 * listeners hook it by name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const HTML_FILTER = 'devxpert_mcp_servers_shortcode_html';

	/**
	 * Singleton instance.
	 *
	 * @since 0.11.0
	 * @var   self|null
	 */
	private static ?self $instance = null;

	/**
	 * True once the inline `<style>` block has been emitted this request, so
	 * it is emitted exactly once however many times the shortcode appears on
	 * the page.
	 *
	 * ## Static CSS only (SEC-005)
	 *
	 * `INLINE_STYLE` below is a static literal. No user-supplied,
	 * DTO-supplied, filter-supplied or attribute-supplied value may ever be
	 * interpolated into it. Future dynamic values (per-shortcode theming,
	 * brand colours) MUST go on the wrapper `<div>` as `data-*` attributes and
	 * be selected with CSS attribute selectors
	 * (`.devxpert-mcp-servers[data-theme="dark"] { … }`) — never concatenated
	 * into the `<style>` block. `esc_html()` and `esc_attr()` do NOT escape
	 * CSS context.
	 *
	 * @since 0.11.0
	 * @var   bool
	 */
	private static bool $style_emitted = false;

	/**
	 * Inline scoped CSS for the shortcode output, emitted at most once per
	 * request per the static-only invariant above. Every selector is prefixed
	 * `.devxpert-mcp-servers` so nothing generic leaks, and borders use
	 * `currentColor` so the widget inherits the theme's text colour.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const INLINE_STYLE = <<<'CSS'
<style type="text/css">
.devxpert-mcp-servers{}
.devxpert-mcp-servers--empty{}
.devxpert-mcp-servers__heading{margin:0 0 1em 0;}
.devxpert-mcp-servers__list{list-style:none;padding:0;margin:0;display:grid;gap:1em;}
.devxpert-mcp-servers__server{border:1px solid currentColor;border-radius:4px;padding:1em;}
.devxpert-mcp-servers__server-name{margin:0 0 0.25em 0;font-size:1.1em;}
.devxpert-mcp-servers__server-desc{margin:0 0 0.75em 0;opacity:0.85;font-size:0.9em;}
.devxpert-mcp-servers__transports{display:grid;gap:0.75em;}
.devxpert-mcp-servers__transport-label{margin:0 0 0.35em 0;font-size:0.95em;}
.devxpert-mcp-servers__dtos{list-style:none;padding:0;margin:0;display:flex;flex-wrap:wrap;gap:0.5em;}
.devxpert-mcp-servers__dto{display:inline-flex;align-items:center;gap:0.35em;padding:0.25em 0.6em;border:1px solid currentColor;border-radius:999px;font-size:0.9em;}
.devxpert-mcp-servers__icon{display:inline-block;width:1.1em;height:1.1em;}
.devxpert-mcp-servers__icon img{max-width:100%;height:auto;display:block;}
</style>
CSS;

	/**
	 * Get the singleton instance.
	 *
	 * @since 0.11.0
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor enforces the singleton.
	 *
	 * A public one would allow duplicate instances, which would fragment
	 * `$style_emitted` across them and emit the style block more than once.
	 */
	private function __construct() {
	}

	/**
	 * Reset the per-request style flag. Test isolation only — production code
	 * must not call this. The flag resets naturally at the process boundary
	 * between requests.
	 *
	 * @since 0.11.0
	 */
	public static function reset_style_emitted_for_tests(): void {
		self::$style_emitted = false;
	}

	/**
	 * Register the shortcode.
	 *
	 * Wired to `init` at priority 20 by `Main::define_public_hooks()`. The
	 * priority is load-bearing for as long as mcp-manager still registers the
	 * same tag at the default 10: `add_shortcode()` silently overwrites on a
	 * duplicate tag, so without this the winner would be decided by plugin
	 * load order. Same reasoning as the embed shortcode next to it.
	 *
	 * @since 0.11.0
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render_shortcode' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed>|string $atts_raw Attributes as WP passes them.
	 * @return string Rendered HTML, or '' when a gate refuses.
	 */
	public function render_shortcode( $atts_raw ): string {
		// Host present, licensed, operator toggle on. A failed gate renders an
		// empty string — never an upsell in someone's published page.
		if ( ! Mcp_Embeds::is_enabled() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'heading'          => '',
				'show_description' => '1',
				'empty_message'    => __( 'You do not have access to any MCP server yet.', 'devxpert-pro' ),
			),
			is_array( $atts_raw ) ? $atts_raw : array(),
			self::SHORTCODE_TAG
		);

		// Anonymous visitors get nothing, silently. The list is per-user by
		// definition, so there is no sensible public rendering of it.
		if ( 0 === get_current_user_id() ) {
			return '';
		}

		// The base already coerces a non-array filter return to []; repeated
		// here in case a subclass override loosens that.
		$data = $this->get_accessible_servers();
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$html = '';
		if ( ! self::$style_emitted ) {
			$html               .= self::INLINE_STYLE;
			self::$style_emitted = true;
		}

		if ( empty( $data ) ) {
			$html .= '<div class="devxpert-mcp-servers devxpert-mcp-servers--empty">';
			$html .= '<p>' . esc_html( (string) $atts['empty_message'] ) . '</p>';
			$html .= '</div>';
		} else {
			$html .= $this->render_server_list( $data, $atts );
		}

		/**
		 * Filter the final rendered HTML.
		 *
		 * Listeners may wrap, decorate or replace the assembled HTML. The
		 * result is returned verbatim without re-escaping — see the
		 * trust-boundary note in this class's docblock.
		 *
		 * @since 0.11.0
		 *
		 * @param string                           $html Assembled HTML.
		 * @param array<int, array<string, mixed>> $data Server list.
		 * @param array<string, mixed>             $atts Normalized attributes.
		 */
		return (string) apply_filters( self::HTML_FILTER, $html, $data, $atts );
	}

	/**
	 * Render the whole list. Escaping happens at each render boundary below,
	 * never earlier — the projections carry raw host strings by contract.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $data Server list.
	 * @param array<string, mixed>             $atts Normalized attributes.
	 */
	private function render_server_list( array $data, array $atts ): string {
		$heading          = (string) $atts['heading'];
		$show_description = '1' === (string) $atts['show_description'];

		$out = '<div class="devxpert-mcp-servers">';

		if ( '' !== $heading ) {
			$out .= '<h2 class="devxpert-mcp-servers__heading">' . esc_html( $heading ) . '</h2>';
		}

		$out .= '<ul class="devxpert-mcp-servers__list">';
		foreach ( $data as $server ) {
			if ( ! is_array( $server ) ) {
				continue;
			}
			$out .= $this->render_server_item( $server, $show_description );
		}
		$out .= '</ul>';
		$out .= '</div>';

		return $out;
	}

	/**
	 * Render one server `<li>`.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $server           Server projection.
	 * @param bool                 $show_description Whether to render the description.
	 */
	private function render_server_item( array $server, bool $show_description ): string {
		$server_id          = isset( $server['server_id'] ) ? (int) $server['server_id'] : 0;
		$server_slug        = isset( $server['server_slug'] ) && is_string( $server['server_slug'] ) ? $server['server_slug'] : '';
		$server_name        = isset( $server['server_name'] ) && is_string( $server['server_name'] ) ? $server['server_name'] : '';
		$server_description = isset( $server['description'] ) && is_string( $server['description'] ) ? $server['description'] : '';
		$transports         = isset( $server['transports'] ) && is_array( $server['transports'] ) ? $server['transports'] : array();

		$out  = '<li class="devxpert-mcp-servers__server"';
		$out .= ' data-server-id="' . esc_attr( (string) $server_id ) . '"';
		$out .= ' data-server-slug="' . esc_attr( $server_slug ) . '">';
		$out .= '<h3 class="devxpert-mcp-servers__server-name">' . esc_html( $server_name ) . '</h3>';

		if ( $show_description && '' !== $server_description ) {
			$out .= '<p class="devxpert-mcp-servers__server-desc">' . esc_html( $server_description ) . '</p>';
		}

		$out .= '<div class="devxpert-mcp-servers__transports">';
		foreach ( $transports as $transport ) {
			if ( ! is_array( $transport ) ) {
				continue;
			}
			$out .= $this->render_transport_section( $transport );
		}
		$out .= '</div>';
		$out .= '</li>';

		return $out;
	}

	/**
	 * Render one transport `<section>`.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $transport Transport projection.
	 */
	private function render_transport_section( array $transport ): string {
		$key   = isset( $transport['key'] ) && is_string( $transport['key'] ) ? $transport['key'] : '';
		$label = isset( $transport['label'] ) && is_string( $transport['label'] ) ? $transport['label'] : '';
		$dtos  = isset( $transport['dtos'] ) && is_array( $transport['dtos'] ) ? $transport['dtos'] : array();

		if ( empty( $dtos ) ) {
			return '';
		}

		$out  = '<section class="devxpert-mcp-servers__transport" data-key="' . esc_attr( $key ) . '">';
		$out .= '<h4 class="devxpert-mcp-servers__transport-label">' . esc_html( $label ) . '</h4>';
		$out .= '<ul class="devxpert-mcp-servers__dtos">';
		foreach ( $dtos as $dto ) {
			if ( ! is_array( $dto ) ) {
				continue;
			}
			$out .= $this->render_dto_item( $dto );
		}
		$out .= '</ul>';
		$out .= '</section>';

		return $out;
	}

	/**
	 * Render one DTO `<li>`.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $dto DTO projection.
	 */
	private function render_dto_item( array $dto ): string {
		$slug = isset( $dto['slug'] ) && is_string( $dto['slug'] ) ? $dto['slug'] : '';
		$name = isset( $dto['name'] ) && is_string( $dto['name'] ) ? $dto['name'] : '';
		$icon = isset( $dto['icon'] ) && is_string( $dto['icon'] ) ? $dto['icon'] : '';

		$out = '<li class="devxpert-mcp-servers__dto" data-slug="' . esc_attr( $slug ) . '">';

		if ( '' !== $icon ) {
			if ( self::icon_is_url( $icon ) ) {
				$out .= '<img class="devxpert-mcp-servers__icon" src="' . esc_url( $icon ) . '" alt="" />';
			} else {
				$out .= '<span class="devxpert-mcp-servers__icon" aria-hidden="true">' . esc_html( $icon ) . '</span>';
			}
		}

		$out .= '<span class="devxpert-mcp-servers__name">' . esc_html( $name ) . '</span>';
		$out .= '</li>';

		return $out;
	}

	/**
	 * Whether an icon string should render as an `<img>`.
	 *
	 * Allowlist, not denylist: only `http://` and `https://` become an image.
	 * Everything else — emoji, dashicon names, relative paths, `data:` URIs —
	 * renders as escaped text. `esc_url()` at the seam strips the remaining
	 * scheme-injection vectors as defence in depth (SEC-003).
	 *
	 * @since 0.11.0
	 *
	 * @param string $icon Icon value from the DTO.
	 */
	private static function icon_is_url( string $icon ): bool {
		return str_starts_with( $icon, 'http://' ) || str_starts_with( $icon, 'https://' );
	}
}
