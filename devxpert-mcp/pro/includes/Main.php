<?php
namespace Devxpert_Pro\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://devxpert.com/
 * @since      0.0.1
 *
 * @package    Devxpert_Pro
 * @subpackage Devxpert_Pro/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      0.0.1
 * @package    Devxpert_Pro
 * @subpackage Devxpert_Pro/includes
 * @author     WPBoilerplate <contact@wpboilerplate.com>
 */
final class Main {

	/**
	 * The single instance of the class.
	 *
	 * @var Devxpert_Pro
	 * @since 0.0.1
	 */
	protected static $_instance = null;

	/**
	 * The autoloader instance.
	 *
	 * @since    0.0.1
	 * @access   protected
	 * @var      Autoloader    $autoloader    The plugin autoloader instance.
	 */
	protected $autoloader;

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    0.0.1
	 * @access   protected
	 * @var      Devxpert_Pro_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    0.0.1
	 * @access   protected
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The plugin dir path
	 *
	 * @since    0.0.1
	 * @access   protected
	 * @var      string    $plugin_path    The string for plugin dir path
	 */
	protected $plugin_path;

	/**
	 * The current version of the plugin.
	 *
	 * @since    0.0.1
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * Plugin directory path.
	 *
	 * @var string
	 */
	protected $plugin_dir;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    0.0.1
	 */
	public function __construct() {

		$this->define_constants();

		$this->plugin_name = 'devxpert-pro';
		$this->plugin_dir = DEVXPERT_PRO_PLUGIN_PATH;

		$this->load_composer_dependencies();

		$this->load_dependencies();

		$this->set_locale();

		$this->load_hooks();
	}

	/**
	 * Main Devxpert_Pro Instance.
	 *
	 * Ensures only one instance of WooCommerce is loaded or can be loaded.
	 *
	 * @since 0.0.1
	 * @static
	 * @see Devxpert_Pro()
	 * @return Devxpert_Pro - Main instance.
	 */
	public static function instance() {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Define WCE Constants
	 */
	private function define_constants() {

		$this->define( 'DEVXPERT_PRO_PLUGIN_BASENAME', plugin_basename( \DEVXPERT_PRO_PLUGIN_FILE ) );
		$this->define( 'DEVXPERT_PRO_PLUGIN_PATH', plugin_dir_path( \DEVXPERT_PRO_PLUGIN_FILE ) );
		$this->define( 'DEVXPERT_PRO_PLUGIN_URL', plugin_dir_url( \DEVXPERT_PRO_PLUGIN_FILE ) );
		$this->define( 'DEVXPERT_PRO_PLUGIN_NAME_SLUG', $this->plugin_name );
		$this->define( 'DEVXPERT_PRO_PLUGIN_NAME', 'Devxpert Pro' );
		// Keep in lockstep with the `Version:` field in devxpert-pro.php.
		// A release that bumps the header MUST bump this literal too — the two
		// are compared on upgrade and CI only validates the header against the
		// release tag, so a stale literal here drifts silently (memory B5).
		$this->define( 'DEVXPERT_PRO_VERSION', '0.11.3' );
	}

	/**
	 * Define constant if not already set
	 * @param  string $name
	 * @param  string|bool $value
	 */
	private function define( $name, $value ) {
		if ( ! defined( $name ) ) {
			define( $name, $value );
		}
	}

	/**
	 * Register all the hook once all the active plugins are loaded
	 *
	 * Uses the plugins_loaded to load all the hooks and filters
	 *
	 * @since    0.0.1
	 * @access   private
	 */
	public function load_hooks() {
		/**
		 * Public plugin-load gate (Public API contract A1 — preserved forever).
		 *
		 * @since 0.0.1
		 */
		apply_filters( 'devxpert_pro_load', true );

		$this->bootstrap_database_tables();

		// Feature 024 — site-wide integration toggles. Sibling axis to the
		// per-server `enabled_slugs` that gates connector profiles: members
		// here are on or off for the WHOLE site. n8n is the only one today.
		// The two are not unified because n8n's admin-issued bearer tokens
		// never reach `/authorize`, which is where the per-server gate runs
		// (memory D24). The per-server axis now lives in devxpert-mcp
		// as `Includes\Connectors\ConnectorSettings`.
		//
		// Attached unconditionally: the descriptor only tells the settings
		// page what to render and what option to read. Whether the n8n TAB
		// appears is still decided by the capability + option checks at `register_n8n_tab()` / the method
		// registration, which are unchanged.
		//
		// The option and filter names are passed verbatim, never derived from
		// the slug — `devxpert_n8n_enabled` is a frozen public string (memory
		// A3) and deriving it would orphan every existing install's stored
		// value (FR-010, FR-011).
		add_filter(
			'devxpert_pro_global_integrations',
			static function ( $integrations ) {
				if ( ! is_array( $integrations ) ) {
					$integrations = array();
				}

				$integrations[] = new \Devxpert_Pro\Includes\Integrations\GlobalIntegration(
					array(
						'slug'               => \Devxpert_Pro\Includes\Fleet\Fleet::SLUG,
						'option'             => \Devxpert_Pro\Includes\Fleet\Fleet::OPTION,
						'filter'             => \Devxpert_Pro\Includes\Fleet\Fleet::FILTER,
						// Explicit opt-in. `true` would be close to meaningless anyway
						// — the registry resolves with get_option( $option, $default )
						// and WordPress only falls back when the ROW is absent, which
						// stops being true the first time anyone saves this tab. For a
						// feature that reaches into other people's websites, off is
						// also the only defensible starting point.
						'default'            => false,
						'priority'           => 30,
						'beta'               => true,
						'section_title'      => __( 'Fleet', 'devxpert-mcp' ),
						'section_intro'      => __( 'Manage other WordPress sites from this one. Each site you add runs the free Devxpert MCP and connects by handing this site a security ID — no passwords are exchanged, and this site proves itself with a signature on every call.', 'devxpert-mcp' ),
						'field_label'        => __( 'Enable Fleet', 'devxpert-mcp' ),
						'toggle_label'       => __( 'Let this site manage other WordPress sites.', 'devxpert-mcp' ),
						'toggle_description' => __( 'Switching this off hides the Fleet menu and stops the fleet tool answering, but does NOT disconnect anything: the sites you manage keep this hub\'s key until you remove them here, or their owner removes this hub there.', 'devxpert-mcp' ),
					)
				);

				$integrations[] = new \Devxpert_Pro\Includes\Integrations\GlobalIntegration(
					array(
						'slug'          => 'n8n',
						'option'        => 'devxpert_n8n_enabled',
						'filter'        => 'devxpert_pro_n8n_enabled',
						'default'       => false,
						'priority'      => 10,
						'section_title' => __( 'n8n Integration', 'devxpert-mcp' ),
						'beta'          => true,
						'section_intro' => __( 'The n8n integration is currently in Beta — the OAuth token issuance and audit-log paths are fully tested, but real-world workflow integrations across self-hosted / cloud / team n8n deployments are still being validated. Feature complete, not yet SLA-covered. Report issues at https://devxpert.com//issues.', 'devxpert-mcp' ),
						'field_label'   => __( 'Enable n8n Tab', 'devxpert-mcp' ),
						'toggle_label'  => __( 'Show the n8n tab on every MCP server admin screen.', 'devxpert-mcp' ),

						// C8 / SEC-002. Load-bearing copy: without it a rushed
						// operator responding to an incident may leave up to 90
						// days of live tokens in the field believing
						// "toggle off = feature off = tokens dead."
						'toggle_description' => __( 'Disabling hides the tab and blocks new token generation but does NOT revoke previously-minted tokens. Existing tokens remain valid until their expiry (max 90 days). To revoke immediately, regenerate the token from each admin\'s account, then disable.', 'devxpert-mcp' ),
					)
				);

				return $integrations;
			}
		);

		// Access-control providers (absorbed from retired user-access-pro).
		// Hooks the GLOBAL `wpb_access_control_register_providers` filter so
		// the 10 providers surface in every consumer's "Who can access"
		// dropdown. Guarded on
		// `\WPBoilerplate\AccessControl\AbstractProvider` — guard and
		//      consume: the vendor autoload carrying this class ships in
		//      devxpert-mcp, so if that plugin is missing or
		//      deactivated this is a silent no-op rather than a fatal.
		add_filter(
			'wpb_access_control_register_providers',
			static function ( $providers ) {
				if ( ! is_array( $providers ) ) {
					$providers = array();
				}
				if ( ! HostDependencies::is_usable( HostDependencies::MCP_MANAGER ) ) {
					return $providers;
				}
				if ( ! class_exists( '\\WPBoilerplate\\AccessControl\\AbstractProvider' ) ) {
					return $providers;
				}
				return \Devxpert_Pro\Includes\AccessControl\Registrar::register( $providers );
			}
		);

		/**
		 * Feature 014: register the MailerPress ability suite (15 abilities
		 * exposing MailerPress contact/campaign/list/tag/note operations to
		 * AI agents via WP core's Abilities API 6.5+). Probe-guarded on
		 * `\MailerPress\Core\Kernel` — silent no-op when MailerPress is not
		 * active on this site. Mirror of the abilities-manager Elementor /
		 * Rank Math conditional-loading pattern (Category_Registrar checks
		 * class_exists before advertising the category, individual abilities
		 * re-check in execute() as defense-in-depth).
		 *
		 * @since 0.10.0
		 */
		if ( HostDependencies::is_usable( HostDependencies::ABILITIES_MANAGER ) ) {
			$this->bootstrap_mailerpress_abilities();
		}

		/**
		 * Register all admin-area hooks via the Loader — enqueues,
		 * landing-page menu registration, and Plugins-screen action
		 * link. See `define_admin_hooks` for the pattern.
		 *
		 * @since 0.3.0
		 */
		$this->define_admin_hooks();

		/**
		 * Register front-end hooks via the Loader — the MCP embed shortcode
		 * and block. AGENTS.md names this the sibling of
		 * `define_admin_hooks()`; see `define_public_hooks` for the pattern.
		 *
		 * @since 0.11.0
		 */
		$this->define_public_hooks();

		/**
		 * Per-server Embeds admin tab. Separate from `define_public_hooks()`
		 * because the tab's base class registers its own hooks rather than
		 * going through the Loader — a carve-out the host plugin sanctions for
		 * that reusable primitive.
		 *
		 * @since 0.11.0
		 */
		$this->register_embeds_tab();

		/**
		 * Settings descriptor for the MCP embeds feature. One descriptor on
		 * the `devxpert_pro_global_integrations` filter is all it takes —
		 * `GlobalIntegrationRegistry` renders the section and the toggle, so
		 * `SettingsMenu` needs no change.
		 *
		 * Option and filter names are passed verbatim rather than derived from
		 * the slug, matching how the n8n descriptor above does it.
		 *
		 * @since 0.11.0
		 */
		add_filter(
			'devxpert_pro_global_integrations',
			static function ( $integrations ) {
				if ( ! is_array( $integrations ) ) {
					$integrations = array();
				}

				$integrations[] = new \Devxpert_Pro\Includes\Integrations\GlobalIntegration(
					array(
						'slug'               => \Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds::SLUG,
						'option'             => \Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds::OPTION,
						'filter'             => \Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds::FILTER,
						// Explicit opt-in, like the n8n descriptor. `true` here was
						// close to meaningless: the registry resolves the toggle with
						// `get_option( $option, $default )`, and WordPress only falls
						// back to a default when the ROW IS ABSENT. The row appears the
						// first time anyone saves the Pro settings tab, so "on by
						// default" held only on sites that had never opened that
						// screen — on by accident of history. Opt-in is also the safer
						// default for a feature whose whole job is publishing to the
						// front end.
						'default'            => false,
						'priority'           => 20,
						'section_title'      => __( 'Frontend Embeds', 'devxpert-mcp' ),
						'section_intro'      => __( 'Publish an MCP server\'s connection methods on the front end, so teammates and members can connect an AI client without being given access to wp-admin. Use the [devxpert_mcp_embed] shortcode or the MCP Connection Guide block, then choose which methods each server exposes on its own Embeds tab.', 'devxpert-mcp' ),
						'field_label'        => __( 'Enable Frontend Embeds', 'devxpert-mcp' ),
						'toggle_label'       => __( 'Allow MCP connection guides to be published on the front end.', 'devxpert-mcp' ),

						// Load-bearing copy: the per-server master toggle is OFF
						// by default, so switching this on does not by itself
						// expose anything. Without saying so, an operator who
						// enables it and sees nothing render will reasonably
						// conclude the feature is broken.
						'toggle_description' => __( 'Switching this on does not publish anything by itself. Each server still has its own Embeds tab where you pick the methods to expose, and every embed remains subject to that server\'s Access Control rules.', 'devxpert-mcp' ),
					)
				);

				return $integrations;
			}
		);

		/**
		 * Feature 012: blocker notice when the hard dependency
		 * `devxpert-mcp` is not active on this site or network.
		 *
		 * @since 0.9.3
		 */
		add_action( 'admin_notices', array( $this, 'render_mcp_manager_missing_notice' ) );
		add_action( 'network_admin_notices', array( $this, 'render_mcp_manager_missing_notice' ) );

		/**
		 * Sibling plugin present but below the floor declared in
		 * `HostDependencies`. Registered unconditionally — the method
		 * self-guards and no-ops when nothing is outdated — so the warning can
		 * never be suppressed by the very gate it is reporting on.
		 *
		 * @since 0.10.0
		 */
		add_action( 'admin_notices', array( $this, 'render_outdated_dependency_notice' ) );
		add_action( 'network_admin_notices', array( $this, 'render_outdated_dependency_notice' ) );

		/**
		 * Feature 012: Quick Setup wizard for the missing-mcp-manager
		 * flow. ActivationRedirect sends the operator there once;
		 * QuickSetupPage renders the
		 * full-screen install prompt at `?page=devxpert-pro-setup`.
		 *
		 * @since 0.9.3
		 */
		/**
		 * The fleet roster table.
		 *
		 * Priority 3 so it lands before `ActivationRedirect::maybe_redirect`
		 * at 5 and `FleetPage::handle_actions`, which reads the roster and
		 * would otherwise race a table that is not there yet on the first
		 * admin request after an upgrade.
		 *
		 * `Activator::activate()` already does this, but activation fires
		 * only once and WordPress skips it entirely on a plugin UPDATE — so
		 * without this hook a site that upgraded in place would have the
		 * Fleet menu and no table behind it, with every roster write failing
		 * silently. Costs one option read per admin request; BerlinDB's
		 * `needs_upgrade()` short-circuits as soon as the stored version
		 * matches, so real DDL runs only on the first request after a bump.
		 *
		 * @since 0.11.0
		 */
		add_action( 'admin_init', array( $this, 'reconcile_database_schemas' ), 3 );

		add_action(
			'admin_init',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\ActivationRedirect::instance(), 'maybe_redirect' ),
			5
		);
		add_action(
			'admin_init',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::instance(), 'maybe_handle_dismiss' ),
			10
		);
		add_action(
			'admin_menu',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::instance(), 'register_page' )
		);
		add_filter(
			'admin_body_class',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::instance(), 'add_body_class' )
		);
		add_action(
			'admin_enqueue_scripts',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::instance(), 'enqueue_assets' )
		);
		add_action(
			'in_admin_header',
			array( \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::instance(), 'suppress_admin_notices' )
		);

	}

	/**
	 * Feature 012: render a non-dismissible blocker notice when
	 * devxpert-mcp is absent. Two branches on install state
	 * (not installed → wp.org install URL; installed but inactive →
	 * core activate URL). Each branch is capability-gated; unauthorized
	 * users see the diagnostic text without a broken button.
	 *
	 * Guard: mcp-manager network- or site-active (SC-004).
	 * All strings escaped; all URLs nonced.
	 *
	 * @return void
	 * @since  0.9.3
	 */
	public function render_mcp_manager_missing_notice(): void {
		// Suppress on the setup wizard itself — the wizard already surfaces
		// the same CTA in a purpose-built layout. Notice returns after Exit.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::PAGE_SLUG === $_GET['page'] ) {
			return;
		}

		// Suppress while core is mid-install of the very dependency we are
		// asking for — the operator clicked our own CTA to get here, so
		// repeating "install this plugin" above the installer's progress log
		// is noise, and the button re-runs the install they are already on.
		if ( $this->is_mcp_manager_install_flow() ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$basename = 'devxpert-mcp/devxpert-mcp.php';

		if ( is_plugin_active_for_network( $basename ) || is_plugin_active( $basename ) ) {
			return;
		}

		$is_installed = array_key_exists( $basename, get_plugins() );
		$is_network   = is_network_admin();

		// Resolve the single call-to-action up front so the markup below stays
		// one flat line: message and CTA side by side rather than stacked.
		$cta_url  = '';
		$cta_text = '';
		$fallback = '';

		if ( $is_installed ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				$cta_url  = wp_nonce_url(
					( $is_network ? network_admin_url( 'plugins.php?action=activate&plugin=' . $basename ) : self_admin_url( 'plugins.php?action=activate&plugin=' . $basename ) ),
					'activate-plugin_' . $basename
				);
				$cta_text = __( 'Activate Devxpert MCP', 'devxpert-mcp' );
			} else {
				$fallback = __( 'Ask your site administrator to activate Devxpert MCP.', 'devxpert-mcp' );
			}
		} elseif ( current_user_can( 'install_plugins' ) ) {
			$cta_url  = wp_nonce_url(
				( $is_network ? network_admin_url( 'update.php?action=install-plugin&plugin=devxpert-mcp' ) : self_admin_url( 'update.php?action=install-plugin&plugin=devxpert-mcp' ) ),
				'install-plugin_devxpert-mcp'
			);
			$cta_text = __( 'Install and activate Devxpert MCP', 'devxpert-mcp' );
		} else {
			$fallback = __( 'Ask your site administrator to install and activate Devxpert MCP.', 'devxpert-mcp' );
		}

		?>
		<div class="notice notice-error">
			<p style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
				<strong>
					<?php
					printf(
						/* translators: %s: minimum required Devxpert MCP version. */
						esc_html__( 'The advanced features need Devxpert MCP %s or newer.', 'devxpert-mcp' ),
						esc_html( HostDependencies::min_version( HostDependencies::MCP_MANAGER ) )
					);
					?>
				</strong>
				<?php if ( '' !== $cta_url ) : ?>
					<a href="<?php echo esc_url( $cta_url ); ?>" class="button button-primary">
						<?php echo esc_html( $cta_text ); ?>
					</a>
				<?php else : ?>
					<em><?php echo esc_html( $fallback ); ?></em>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the "sibling plugin is too old" notice.
	 *
	 * Sibling of `render_mcp_manager_missing_notice()` and mutually exclusive
	 * with it by construction: that one fires when the host is absent, this one
	 * only when a sibling is PRESENT but below the floor declared in
	 * `HostDependencies`. Both are non-dismissible — an incompatible host is a
	 * blocked state, not an advisory.
	 *
	 * Guards mirror the missing notice: the setup wizard, and
	 * core's own install/upgrade screen (where the operator already landed via
	 * this CTA).
	 *
	 * @return void
	 * @since  0.10.0
	 */
	public function render_outdated_dependency_notice(): void {
		$outdated = HostDependencies::outdated();
		if ( empty( $outdated ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::PAGE_SLUG === $_GET['page'] ) {
			return;
		}

		if ( $this->is_mcp_manager_install_flow() ) {
			return;
		}

		$is_network = is_network_admin();

		foreach ( $outdated as $dependency ) {
			$basename = (string) $dependency['basename'];

			// Core's upgrade route takes the BASENAME (unlike install, which
			// takes the wp.org slug) and nonces it the same way.
			$cta_url  = '';
			$fallback = '';

			if ( current_user_can( 'update_plugins' ) ) {
				$upgrade_path = 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $basename );
				$cta_url      = wp_nonce_url(
					( $is_network ? network_admin_url( $upgrade_path ) : self_admin_url( $upgrade_path ) ),
					'upgrade-plugin_' . $basename
				);
			} else {
				$fallback = sprintf(
					/* translators: %s: sibling plugin name */
					__( 'Ask your site administrator to update %s.', 'devxpert-mcp' ),
					$dependency['label']
				);
			}

			?>
			<div class="notice notice-error">
				<p style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
					<strong>
						<?php
						printf(
							/* translators: 1: sibling plugin name, 2: required version, 3: installed version */
							esc_html__( 'The advanced features need %1$s %2$s or newer. Version %3$s is installed, so the related features are paused.', 'devxpert-mcp' ),
							esc_html( (string) $dependency['label'] ),
							esc_html( (string) $dependency['required'] ),
							esc_html( (string) $dependency['installed'] )
						);
						?>
					</strong>
					<?php if ( '' !== $cta_url ) : ?>
						<a href="<?php echo esc_url( $cta_url ); ?>" class="button button-primary">
							<?php
							printf(
								/* translators: %s: sibling plugin name */
								esc_html__( 'Update %s', 'devxpert-mcp' ),
								esc_html( (string) $dependency['label'] )
							);
							?>
						</a>
					<?php else : ?>
						<em><?php echo esc_html( $fallback ); ?></em>
					<?php endif; ?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Is this request core's plugin installer working on devxpert-mcp?
	 *
	 * Covers `update.php?action=install-plugin|upgrade-plugin&plugin=<slug>`,
	 * which is where both the admin notice's CTA and the Quick Setup wizard's
	 * "Install & Continue" button land.
	 *
	 * @return bool
	 * @since  0.9.3
	 */
	private function is_mcp_manager_install_flow(): bool {
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';

		if ( 'update.php' !== $pagenow ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check; core verifies its own nonce.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$plugin = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! in_array( $action, array( 'install-plugin', 'upgrade-plugin' ), true ) ) {
			return false;
		}

		$slug = \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::MCPM_SLUG;

		// `install-plugin` passes the bare slug; `upgrade-plugin` passes the
		// full `dir/file.php` basename.
		return $plugin === $slug || $plugin === \Devxpert_Pro\Admin\Partials\QuickSetup\QuickSetupPage::MCPM_BASENAME;
	}

	/**
	 * Register all of the hooks related to the admin-area functionality
	 * of the plugin — the AI Connectors tab enqueue, the Plugins-screen
	 * action link, the shared settings tab, and the shared-notices filter.
	 *
	 * `plugin_action_links` is registered as a filter (WordPress fires
	 * it via `apply_filters`) at priority 1000 with 2 accepted args to
	 * match the boilerplate shape and land after other plugins' entries.
	 *
	 * @return void
	 * @since  0.3.0
	 * @access private
	 */
	/**
	 * Register this plugin's tables with BerlinDB on EVERY request.
	 *
	 * Per the house convention `DEC-BERLINDB-TABLE-REQUEST-BOOT`, mirrored
	 * from `Devxpert_MCP\Includes\Main::bootstrap_database_tables()`.
	 *
	 * Instantiating the Table subclass is what registers the physical table
	 * name with BerlinDB's DB interface. Without it a Query falls back to
	 * using `$table_alias` as its FROM clause — and the failure is silent: it
	 * returns an empty result set rather than erroring, so nothing in the logs
	 * points at the cause.
	 *
	 * Separate from `reconcile_database_schemas()` on purpose, and NOT
	 * foldable into it. That one runs on `admin_init` and may run DDL; this
	 * one must run on front-end and REST requests too, because serving MCP
	 * calls is the hub's entire job and `admin_init` never fires there. Doing
	 * only the activation-time or admin-time call would leave every
	 * `toolset/fleet` request reporting an empty fleet — confirmed by testing,
	 * not theorised.
	 *
	 * Cheap: the constructor registers names and sets prefixes. It reads no
	 * options and runs no queries; the version check lives in
	 * `maybe_upgrade()`, which this does not call.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	private function bootstrap_database_tables(): void {
		\Devxpert_Pro\Includes\Database\FleetSites\Table::instance();
		\Devxpert_Pro\Includes\Database\FleetJobs\Table::instance();
		\Devxpert_Pro\Includes\Database\FleetJobSites\Table::instance();
	}

	/**
	 * Create or upgrade this plugin's own tables on `admin_init`.
	 *
	 * Deliberately narrow. Every table these two plugins share belongs to
	 * devxpert-mcp, which reconciles its own on the same hook — this
	 * one touches only `devxpert_pro_fleet_sites`, the single table Pro owns.
	 *
	 * The migration follows the reconcile rather than preceding it, because
	 * it inserts into the table the reconcile is responsible for creating.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function reconcile_database_schemas(): void {
		\Devxpert_Pro\Includes\Database\FleetSites\Table::instance()->maybe_upgrade();
		\Devxpert_Pro\Includes\Database\FleetJobs\Table::instance()->maybe_upgrade();
		\Devxpert_Pro\Includes\Database\FleetJobSites\Table::instance()->maybe_upgrade();
		\Devxpert_Pro\Includes\Fleet\Roster::maybe_migrate();
	}

	private function define_admin_hooks() {

		$plugin_admin = new \Devxpert_Pro\Admin\Main( $this->plugin_name, DEVXPERT_PRO_VERSION );

		// Feature 013 (T021): n8n admin JS + CSS bundle enqueue.
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'maybe_enqueue_n8n_admin_app' );

		/**
		 * Plugins-screen "Settings" action link. The custom landing page
		 * was removed in 0.7.0; the Menu class now only owns this link.
		 */
		$main_menu = new \Devxpert_Pro\Admin\Partials\Menu( $this->plugin_name, DEVXPERT_PRO_VERSION );
		$this->loader->add_filter( 'plugin_action_links', $main_menu, 'plugin_action_links', 1000, 2 );

		// Feature 003 T061 (US3): register the AI Connectors settings tab
		// on the shared ?page=devxpert-settings page. NOT probe-guarded —
		// the "Delete all data on uninstall" checkbox must be visible +
		// editable at all times regardless of who owns the OAuth code
		// (spec.md Clarifications Q4).
		$settings_menu = new \Devxpert_Pro\Admin\Partials\SettingsMenu();
		$this->loader->add_action( 'admin_init', $settings_menu, 'register_settings' );
		$this->loader->add_filter( 'devxpert_settings_tabs', $settings_menu, 'register_tab', 10, 1 );
	}

	/**
	 * Register the front-end surfaces of the MCP embeds feature.
	 *
	 * Everything here goes on `init` at priority **20**, and that priority is
	 * load-bearing. While devxpert-mcp still registers the same
	 * `devxpert_mcp_embed` and `devxpert_mcp_servers` tags, `add_shortcode()`
	 * silently overwrites on a duplicate tag and the winner would otherwise be
	 * decided by alphabetical plugin load order — which happens to favour this
	 * plugin today, and would stop doing so the moment either plugin's folder
	 * is renamed. Priority 20 makes these copies win deliberately instead.
	 * Both of the host's registrations sit at the default 10.
	 *
	 * Hooked unconditionally; the host-dependency and toggle gates
	 * live inside the callbacks (`Mcp_Embeds::is_enabled()`), matching how the
	 * n8n tab and the access-control providers are gated. A failed gate
	 * returns an empty string in someone's published page.
	 *
	 * `[devxpert_mcp_servers]` is the user-scoped index: every MCP server the
	 * signed-in visitor can reach, with the connection methods published on
	 * each. Its data-only base `Abstract_User_Servers_Renderer` is the
	 * extension surface for companion plugins (BuddyBoss add-on, WooCommerce
	 * My Account, WPUM, MemberPress); this wiring registers only the
	 * first-party concrete renderer.
	 *
	 * @return void
	 * @since  0.11.0
	 * @access private
	 */
	private function define_public_hooks() {

		$embeds = \Devxpert_Pro\Includes\McpEmbeds\Mcp_Embed_Renderer::instance();

		$this->loader->add_action( 'init', $embeds, 'register_shortcode', 20 );
		$this->loader->add_action( 'init', $embeds, 'register_block', 20 );

		$user_servers = \Devxpert_Pro\Includes\McpEmbeds\UserServers\User_Servers_Block::instance();

		$this->loader->add_action( 'init', $user_servers, 'register_shortcode', 20 );

		/**
		 * Fleet — the hub half.
		 *
		 * Every ability registers unconditionally and gates inside its own
		 * callbacks, so a curated tool row an operator ticked keeps meaning
		 * the same thing across a toggle. The admin page
		 * checks the gate before adding its menu, because a menu for a
		 * feature that cannot run is worse than no menu.
		 *
		 * ## Several abilities, not one with an `action` enum
		 *
		 * The shape now matches the one an assistant already meets on every
		 * managed site — discover, read the schema, execute — instead of a
		 * convention that existed only here. The old single tool also had to
		 * annotate itself as "assume the worst", because what it did depended
		 * on the tool it relayed; split up, the three that read a local table
		 * can say so honestly.
		 *
		 * This does not reopen the "one tool per site" question. That argument
		 * was about an UNBOUNDED list — a tool per managed site, forcing every
		 * assistant to reconnect whenever an agency took on a client. Seven is
		 * fixed however large the fleet gets.
		 *
		 * Both filters are declared once, for all of them, by Ability_Support:
		 * the first makes an ability callable at all, and because being
		 * tool-level marks a slug protected, the second is what keeps them on
		 * the Fleet tab. Wiring one without the other leaves abilities that
		 * are either invisible or refuse every call.
		 */
		$fleet_support = \Devxpert_Pro\Includes\Fleet\Ability_Support::class;

		$this->loader->add_action( 'wp_abilities_api_categories_init', $fleet_support, 'register_category' );
		$this->loader->add_filter( 'devxpert_mcp_tool_abilities', $fleet_support, 'filter_tool_abilities' );
		$this->loader->add_filter( 'devxpert_abilities_manager_groupable_protected_slugs', $fleet_support, 'filter_groupable_protected_slugs' );
		$this->loader->add_filter( 'devxpert_mcp_server_instructions', $fleet_support, 'filter_server_instructions', 10, 3 );

		// Puts the Fleet tool in the Devxpert type's defaults, so "Reset to
		// Type Defaults" restores it instead of quietly dropping it.
		$this->loader->add_filter( 'devxpert_mcp_server_type_tools', $fleet_support, 'filter_server_type_tools', 10, 2 );

		foreach (
			array(
				\Devxpert_Pro\Includes\Fleet\Toolset_Fleet_Ability::class,
				\Devxpert_Pro\Includes\Fleet\List_Sites_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Site_Tools_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Tool_Info_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Call_Site_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Ask_Sites_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Add_Site_Ability::class,
				\Devxpert_Pro\Includes\Fleet\Remove_Site_Ability::class,
			) as $fleet_site_ability
		) {
			$this->loader->add_action( 'wp_abilities_api_init', $fleet_site_ability, 'register' );
		}

		// Puts the Fleet tool on servers created before Pro existed. Priority 6
		// matches the host's own backfills: after seeding, and in a normal
		// admin request rather than inside a schema migration.
		$this->loader->add_action(
			'admin_init',
			\Devxpert_Pro\Includes\Fleet\Tool_Backfill::class,
			'maybe_backfill',
			6
		);

		$fleet_page = \Devxpert_Pro\Admin\Partials\FleetPage::instance();
		$this->loader->add_action( 'admin_menu', $fleet_page, 'register_menu' );
		$this->loader->add_action( 'admin_init', $fleet_page, 'handle_actions' );
	}

	/**
	 * Register the per-server Embeds admin tab.
	 *
	 * Guard and consume: the base class this tab extends ships inside
	 * devxpert-mcp, so the `class_exists()` probe is what keeps this a
	 * silent no-op rather than a fatal when that plugin is missing or
	 * deactivated. The probe must come first — referencing `EmbedsTab` at all
	 * triggers the autoloader, which would then try to resolve a parent class
	 * that is not there.
	 *
	 * The host check is deliberately the cheap one here (no option read):
	 * `GlobalIntegrationRegistry` memoizes on first read, and reading the
	 * toggle this early would snapshot it before every descriptor has been
	 * contributed. The full `Mcp_Embeds::is_enabled()` check is re-applied
	 * inside the tab's own state methods.
	 *
	 * @return void
	 * @since  0.11.0
	 * @access private
	 */
	private function register_embeds_tab() {

		if ( ! \Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds::host_is_present() ) {
			return;
		}

		if ( ! class_exists( '\\Devxpert_MCP\\Admin\\Partials\\ServerTabs\\AbstractReactMountServerTab' ) ) {
			return;
		}

		\Devxpert_Pro\Admin\ServerTabs\EmbedsTab::register();
	}

	/**
	 * Feature 014: hand off ability registration to the dedicated Bootstrap.
	 *
	 * Mirror of `Devxpert_Abilities_Manager\Includes\Abilities\Devxpert_Core_Abilities_Bootstrap`
	 * pattern (two entry points: `register_category_callbacks( $loader )` for the
	 * `wp_abilities_api_init` hook, and `register_abilities()` for the
	 * per-integration `class_exists()`-gated instantiation).
	 *
	 * Extending with a new integration is a two-line change inside the Bootstrap:
	 * one `class_exists()` guard + a corresponding `register_<host>_abilities()`
	 * method. Third parties can hook `devxpert_pro_register_abilities` to
	 * register their own gated ability groups without touching devxpert-pro.
	 *
	 * @return void
	 * @since  0.10.0
	 * @access private
	 */
	private function bootstrap_mailerpress_abilities(): void {
		$bootstrap = \Devxpert_Pro\Includes\Abilities\Devxpert_Pro_Abilities_Bootstrap::instance();

		// Category-registrar callbacks (self-guarded on host-plugin presence
		// inside each `register()`).
		$bootstrap->register_category_callbacks( $this->loader );

		// Instantiate ability classes on `plugins_loaded @ 20`. This is the
		// same hook point the abilities-manager uses for its own 176-ability
		// registration (`Devxpert_Core_Abilities_Bootstrap::register_abilities()`)
		// and it satisfies two timing constraints:
		//   1. Host plugins (MailerPress @ plugins_loaded 10, etc.) have already
		//      loaded → their probe class exists → `is_available()` returns true.
		//   2. mcp-manager's `Devxpert_Ability_Library_Registry::collect()` runs on
		//      `init` — LATER than `plugins_loaded @ 20` — so each ability's
		//      `Ability_Definition::__construct` has time to attach its filter
		//      callback before collection fires. Hooking on `init` (even @ 1)
		//      is too late: the collection filter has already been applied,
		//      abilities never appear on the Abilities table.
		$this->loader->add_action( 'plugins_loaded', $bootstrap, 'register_abilities', 20 );

		// Declare one toolset per integration on the abilities manager's
		// `devxpert_toolset_integrations` filter. Attached unconditionally and as early as the loader
		// runs (`plugins_loaded @ 0`): the manager resolves and MEMOISES that filter the first time
		// anything asks for the integration list, which happens on `wp_abilities_api_init`, so a
		// callback added later would never be seen. Whether the manager is actually present is decided
		// inside the callback, not here.
		$this->loader->add_filter( 'devxpert_toolset_integrations', $bootstrap, 'declare_toolsets' );
	}

	/**
	 * Feature 013 (T016): filter callback that injects the n8n per-server tab
	 * into mcp-manager's tab framework at priority 36 (immediately after
	 * AIConnectorsTab at 35).
	 *
	 * Double-gates visibility (belt-and-braces per FR-003): both this callback
	 * AND N8nTab::visible_for() call N8nTab::is_enabled().
	 *
	 * @param array<int, mixed>    $tabs   Tab-seed array.
	 * @param array<string, mixed> $server MCP server row.
	 * @return array<int, mixed>
	 * @since 0.10.0
	 */
	public function register_n8n_tab( $tabs, $server ): array {
		unset( $server );

		if ( ! is_array( $tabs ) ) {
			$tabs = array();
		}

		// Feature 020: on a Connect-capable host the n8n method registers at
		// level 2 (`register_n8n_method()`) instead of as a top-level tab.
		if ( \Devxpert_Pro\Includes\HostCapabilities::has_connect_tab() ) {
			return $tabs;
		}

		if ( ! \Devxpert_Pro\Admin\ServerTabs\N8nTab::is_enabled() ) {
			return $tabs;
		}

		$tabs[] = array(
			'slug'            => 'n8n',
			'label'           => __( 'n8n', 'devxpert-mcp' ),
			'priority'        => 36,
			'_builtin'        => false,
			'visible_callback' => array( \Devxpert_Pro\Admin\ServerTabs\N8nTab::class, 'is_enabled' ),
			'render_callback' => static function ( $server_row ) {
				$tab = new \Devxpert_Pro\Admin\ServerTabs\N8nTab();
				$tab->render( $server_row );
			},
		);

		return $tabs;
	}

	/**
	 * Feature 013 (T024 / C9 / SEC-005): default `error_log`-based subscriber
	 * for admin-issued n8n token issuance events. Short-circuits unless
	 * `$metadata['flow'] === 'n8n_admin'` so non-Feature-013 fires (user-OAuth
	 * flows via TokenController.php that pass only 4 args → $metadata defaults
	 * to `[]`) never spam the log.
	 *
	 * Emits when either `DEVXPERT_PRO_AUDIT_LOG` OR `WP_DEBUG_LOG` is truthy.
	 * Payload keys are all coalesced to defaults so a malformed metadata array
	 * cannot throw and interrupt the parent request.
	 *
	 * @param int    $token_id       Token row id.
	 * @param string $client_id      Client id.
	 * @param int    $user_id        Issuing admin's user id.
	 * @param string $connector_slug Always 'n8n' for Feature 013 fires.
	 * @param array  $metadata       Extended payload — see contracts/hooks.md.
	 * @return void
	 * @since 0.10.0
	 */
	public function maybe_log_n8n_token_issuance( $token_id, $client_id, $user_id, $connector_slug, $metadata = array() ): void {
		unset( $token_id, $client_id, $connector_slug ); // Read from $metadata below.

		if ( ! is_array( $metadata ) || ( $metadata['flow'] ?? '' ) !== 'n8n_admin' ) {
			return;
		}

		$enabled = ( defined( 'DEVXPERT_PRO_AUDIT_LOG' ) && DEVXPERT_PRO_AUDIT_LOG )
				|| ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG );
		if ( ! $enabled ) {
			return;
		}

		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf(
				'[audit] n8n_token_issued user=%d server=%d ttl=%d expires=%d regen=%s',
				(int) $user_id,
				(int) ( $metadata['server_id'] ?? 0 ),
				(int) ( $metadata['ttl_seconds'] ?? 0 ),
				(int) ( $metadata['expires_at'] ?? 0 ),
				! empty( $metadata['regenerated'] ) ? 'true' : 'false'
			)
		);
	}

	/**
	 * Feature 020: registers the n8n method on the host's level-2 filter.
	 *
	 * Entry priority 40 is the slot the host reserves for this plugin — its own
	 * built-ins occupy 10/20/30/50 and deliberately leave 40 empty.
	 *
	 * Keeps the same gate as the level-1 callback (FR-003):
	 * `N8nTab::is_enabled()`, checked both here and again in
	 * `visible_callback`.
	 *
	 * @param array<int, mixed>    $methods The method-seed array.
	 * @param array<string, mixed> $server  MCP server row.
	 * @return array<int, mixed>
	 * @since 0.9.10
	 */
	public function register_n8n_method( $methods, $server ): array {
		unset( $server );

		if ( ! is_array( $methods ) ) {
			$methods = array();
		}

		if ( ! \Devxpert_Pro\Includes\HostCapabilities::has_connect_tab() ) {
			return $methods;
		}

		if ( ! \Devxpert_Pro\Admin\ServerTabs\N8nTab::is_enabled() ) {
			return $methods;
		}

		$methods[] = array(
			'slug'             => 'n8n',
			'label'            => __( 'n8n', 'devxpert-mcp' ),
			'priority'         => 40,
			'_builtin'         => false,
			'visible_callback' => array( \Devxpert_Pro\Admin\ServerTabs\N8nTab::class, 'is_enabled' ),
			'render_callback'  => static function ( $server_row ) {
				$tab = new \Devxpert_Pro\Admin\ServerTabs\N8nTab();
				$tab->render( $server_row );
			},
		);

		return $methods;
	}

	/**
	 * Load the required composer dependencies for this plugin.
	 *
	 * @since    0.0.1
	 * @access   private
	 */
	private function load_composer_dependencies() {

		/**
		 * Add composer file
		 */
		$plugin_path = DEVXPERT_PRO_PLUGIN_PATH;

		if ( file_exists( $plugin_path . 'vendor/autoload_packages.php' ) ) {
			require_once $plugin_path . 'vendor/autoload_packages.php';
		}
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    0.0.1
	 * @access   private
	 */
	private function load_dependencies() {

		$this->loader = Loader::instance();
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Devxpert_Pro_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    0.0.1
	 * @access   private
	 */
	private function set_locale() {
		$i18n = new I18n();

		// Now attach it to `init`, not `plugins_loaded`
		$this->loader->add_action( 'init', $i18n, 'do_load_textdomain' );
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    0.0.1
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     0.0.1
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     0.0.1
	 * @return    Devxpert_Pro_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * The reference to the autoloader instance.
	 *
	 * @since     0.0.1
	 * @return    Autoloader    The plugin autoloader instance.
	 */
	public function get_autoloader() {
		return $this->autoloader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     0.0.1
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}
}
