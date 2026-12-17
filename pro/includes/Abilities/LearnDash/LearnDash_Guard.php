<?php
/**
 * LearnDash availability + dispatch helper for the devxpert-pro LearnDash
 * ability suite.
 *
 * Sibling of `GeoDirectory_Guard` (Feature 022) and `MailerPress_Guard`
 * (Feature 014) — same shape, different probe / category / prefix / namespace.
 * Kept as a separate class so each integration owns its own frozen constants
 * and can evolve independently (D16).
 *
 * LearnDash-specific concerns this guard absorbs so no ability has to:
 *
 *   - **Post-type slugs are not literals.** `LDLMS_Post_Types` maps keys to
 *     slugs through the `learndash_custom_post_types` filter, so a site can
 *     remap them. Every ability resolves via `post_type()`. Note the trap that
 *     the Group slug is the bare `groups`, not `sfwd-groups`.
 *   - **The `ldlms` REST namespace is not a reliable transport.** Its route
 *     bases are admin-renameable (LearnDash → Settings → REST API) and the
 *     whole namespace has a kill-switch, so the suite dispatches through
 *     LearnDash's PHP functions instead. `dispatch_rest()` exists only for the
 *     narrow cases where a V2 controller does work we would otherwise
 *     reimplement, and it resolves the base from settings rather than
 *     hardcoding.
 *   - **Add-on presence changes the available surface.** Achievements and
 *     Certificate Builder each add a tranche of abilities. The `has_*()` probes
 *     let the bootstrap register those tranches conditionally and let the
 *     abilities themselves decline cleanly if an add-on is deactivated between
 *     registration and invocation.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash;

defined( 'ABSPATH' ) || exit;

final class LearnDash_Guard {

	/**
	 * The FQN of the LearnDash bootstrap class.
	 *
	 * Kept for convention parity with the sibling guards, but deliberately NOT
	 * what `is_available()` tests — see that method.
	 */
	public const PROBE_CLASS = '\\SFWD_LMS';

	/**
	 * Frozen ability-category slug — every LearnDash ability MUST declare
	 * `category => self::CATEGORY` so the abilities-manager groups them under
	 * one card. Also used by `Category_Registrar`.
	 */
	public const CATEGORY = 'devxpert-learndash';

	/**
	 * Namespace prefix for every ability `name`, e.g. `learndash/list-courses`.
	 * Kept distinct from CATEGORY per D16 so the agent-facing identifier and the
	 * provider-brand grouping can evolve independently.
	 */
	public const NAME_PREFIX = 'learndash';

	/**
	 * Human-readable category label for the abilities-manager UI.
	 */
	public const CATEGORY_LABEL = 'Devxpert Pro — LearnDash';

	/**
	 * Top-level `tab_group` for the abilities-manager Integrations page.
	 */
	public const TAB_GROUP = 'learndash';

	/**
	 * LearnDash's current REST namespace. Only used by `dispatch_rest()`.
	 */
	public const REST_NAMESPACE = 'ldlms/v2';

	/**
	 * Minimum LearnDash version the suite is written against.
	 *
	 * 5.0.0 deprecated a large batch of 3.x/4.x functions and this suite calls
	 * the replacements, so an older LearnDash would fatal rather than degrade.
	 */
	public const MIN_VERSION = '5.0.0';

	/**
	 * Cheap presence check — is LearnDash loaded and usable in this process?
	 *
	 * Deliberately not `class_exists( self::PROBE_CLASS )`. `SFWD_LMS` is
	 * declared inside a conditional and loads later than the constant, while
	 * every ability in this suite calls LearnDash's procedural layer rather
	 * than that class. Probing the function we actually depend on is both
	 * earlier and more honest. Mirrors the in-repo precedent at
	 * `includes/AccessControl/Providers/LearnDashGroup.php:31`.
	 */
	public static function is_available(): bool {
		return defined( 'LEARNDASH_VERSION' )
			&& function_exists( 'learndash_get_post_type_slug' );
	}

	/**
	 * Is the loaded LearnDash new enough for the functions this suite calls?
	 */
	public static function is_supported_version(): bool {
		if ( ! defined( 'LEARNDASH_VERSION' ) ) {
			return false;
		}
		return version_compare( (string) LEARNDASH_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * Is the Achievements add-on installed and active?
	 *
	 * Constant only, because this is the REGISTRATION-time question and the
	 * classes do not exist yet when it is asked. The add-on boots inside
	 * `learndash_init`, which LearnDash fires on `init @ 1`
	 * (`includes/class-ld-lms.php:294`), while abilities register on
	 * `plugins_loaded @ 20` — a whole hook earlier. Probing for the class here
	 * is always false, and the entire tranche silently fails to register.
	 *
	 * Use `has_achievements()` for the execute-time question instead.
	 */
	public static function has_achievements_plugin(): bool {
		return defined( 'LEARNDASH_ACHIEVEMENTS_VERSION' );
	}

	/**
	 * Is the Achievements add-on active AND booted?
	 *
	 * The EXECUTE-time question, where both halves are load-bearing: the add-on
	 * skips its boot entirely under WP-CLI (`learndash-achievements.php:84`), so
	 * a constant-only check here would let an ability call classes that do not
	 * exist in that context.
	 *
	 * Note: never probe `LearnDash_Achievements` — that is the deprecated shim
	 * and touching it emits `_deprecated_file()` notices.
	 */
	public static function has_achievements(): bool {
		return self::has_achievements_plugin()
			&& class_exists( '\\LearnDash\\Achievements\\Achievement' );
	}

	/**
	 * Is the Certificate Builder add-on installed and active?
	 *
	 * Registration-time counterpart of `has_certificate_builder()`. This one
	 * happens to hold at `plugins_loaded` either way — Certificate Builder
	 * `require_once`s its classmap unconditionally at file load rather than
	 * inside `learndash_init` — but it is kept symmetric with Achievements so
	 * the bootstrap has one consistent rule and cannot regress if the add-on
	 * changes when it registers its classes.
	 */
	public static function has_certificate_builder_plugin(): bool {
		return defined( 'LEARNDASH_CERTIFICATE_BUILDER_VERSION' );
	}

	/**
	 * Is the Certificate Builder add-on active AND booted?
	 *
	 * Same two-part reasoning as `has_achievements()` — the constants load
	 * unconditionally, the controller only inside `learndash_init`, and the
	 * boot is skipped under WP-CLI (`learndash-certificate-builder.php:83`).
	 */
	public static function has_certificate_builder(): bool {
		return self::has_certificate_builder_plugin()
			&& class_exists( '\\LearnDash_Certificate_Builder\\Controller\\Certificate_Builder' );
	}

	/**
	 * Resolve a LearnDash post-type key to its registered slug.
	 *
	 * Keys are `course`, `lesson`, `topic`, `quiz`, `question`, `group`,
	 * `assignment`, `essay`, `certificate`, `exam`, `coupon`, `transaction`.
	 * Always resolved at runtime because the map passes through the
	 * `learndash_custom_post_types` filter.
	 *
	 * @param string $key LearnDash post-type key.
	 * @return string Registered slug, or '' when LearnDash is absent.
	 */
	public static function post_type( string $key ): string {
		if ( ! function_exists( 'learndash_get_post_type_slug' ) ) {
			return '';
		}
		return (string) \learndash_get_post_type_slug( $key );
	}

	/**
	 * Fetch a post, asserting it is of the expected LearnDash type.
	 *
	 * Guards every `get-`, `manage-` and `delete-` ability against being handed
	 * an ID that belongs to some unrelated post type.
	 *
	 * @param int    $post_id Candidate post ID.
	 * @param string $key     LearnDash post-type key, e.g. `course`.
	 * @return \WP_Post|null
	 */
	public static function resolve_post( int $post_id, string $key ): ?\WP_Post {
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}
		$slug = self::post_type( $key );
		if ( '' === $slug || $post->post_type !== $slug ) {
			return null;
		}
		return $post;
	}

	/**
	 * Canned envelope for when LearnDash is not loaded.
	 *
	 * @return array<string, mixed>
	 */
	public static function unavailable_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'LearnDash LMS is not active on this site. Install and activate LearnDash to use this ability.', 'devxpert-pro' ),
			'error_code' => 'learndash_unavailable',
		);
	}

	/**
	 * Canned envelope for a LearnDash older than this suite supports.
	 *
	 * @return array<string, mixed>
	 */
	public static function unsupported_version_envelope(): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: installed LearnDash version, 2: minimum supported version */
				__( 'LearnDash %1$s is older than the minimum supported version %2$s. Update LearnDash to use this ability.', 'devxpert-pro' ),
				defined( 'LEARNDASH_VERSION' ) ? (string) LEARNDASH_VERSION : __( '(unknown)', 'devxpert-pro' ),
				self::MIN_VERSION
			),
			'error_code' => 'learndash_unsupported_version',
		);
	}

	/**
	 * Canned envelope for an ability whose add-on is absent.
	 *
	 * @param string $addon Human-readable add-on name.
	 * @return array<string, mixed>
	 */
	public static function addon_required_envelope( string $addon ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: %s: LearnDash add-on name */
				__( 'This ability requires the LearnDash %s add-on, which is not active on this site.', 'devxpert-pro' ),
				$addon
			),
			'error_code' => 'learndash_addon_required',
		);
	}

	/**
	 * Canned envelope for an ID that is missing or of the wrong post type.
	 *
	 * @param string $key     LearnDash post-type key, e.g. `course`.
	 * @param int    $post_id The rejected ID.
	 * @return array<string, mixed>
	 */
	public static function not_found_envelope( string $key, int $post_id ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: LearnDash entity type, 2: submitted post ID */
				__( 'No %1$s found with ID %2$d on this site.', 'devxpert-pro' ),
				$key,
				$post_id
			),
			'error_code' => 'learndash_not_found',
		);
	}

	/**
	 * Canned envelope for a LearnDash symbol this suite expects but cannot find.
	 *
	 * Distinguishes "LearnDash changed underneath us" from "LearnDash is off",
	 * which is the difference between a bug report and a support answer.
	 *
	 * @param string $symbol Missing function or class name.
	 * @return array<string, mixed>
	 */
	public static function missing_api_envelope( string $symbol ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: %s: LearnDash function or class name */
				__( 'This ability expected LearnDash to provide %s, which is not available. The installed LearnDash version may be incompatible.', 'devxpert-pro' ),
				$symbol
			),
			'error_code' => 'learndash_missing_api',
		);
	}

	/**
	 * Canned envelope for the top-level try/catch in every ability's
	 * `execute()`. Never leaks exception details into the wire body.
	 *
	 * @return array<string, mixed>
	 */
	public static function exception_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'LearnDash ability handler threw an unexpected exception. Check the WordPress debug log.', 'devxpert-pro' ),
			'error_code' => 'learndash_ability_exception',
		);
	}

	/**
	 * Shared precondition check for every ability's `execute()`.
	 *
	 * Returns an error envelope when LearnDash is absent or too old, or null
	 * when it is safe to proceed.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function preflight(): ?array {
		if ( ! self::is_available() ) {
			return self::unavailable_envelope();
		}
		if ( ! self::is_supported_version() ) {
			return self::unsupported_version_envelope();
		}
		return null;
	}

	/**
	 * Wrap a successful payload in the house envelope.
	 *
	 * @param mixed $data Payload.
	 * @return array<string, mixed>
	 */
	public static function success( $data ): array {
		return array(
			'success' => true,
			'data'    => self::normalize( $data ),
		);
	}

	/**
	 * Wrap a failure in the house envelope.
	 *
	 * @param string $message    Human-readable cause.
	 * @param string $error_code Machine-readable code.
	 * @return array<string, mixed>
	 */
	public static function failure( string $message, string $error_code ): array {
		return array(
			'success'    => false,
			'message'    => $message,
			'error_code' => $error_code,
		);
	}

	/**
	 * Normalize an arbitrary LearnDash return value into the house envelope.
	 *
	 * @param mixed $result WP_Error, WP_REST_Response, or a plain payload.
	 * @return array<string, mixed>
	 */
	public static function to_envelope( $result ): array {
		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => $result->get_error_code(),
			);
		}

		if ( $result instanceof \WP_REST_Response ) {
			$data   = $result->get_data();
			$status = $result->get_status();

			if ( $status >= 200 && $status < 300 ) {
				return array(
					'success' => true,
					'data'    => self::normalize( $data ),
				);
			}

			$data = is_object( $data ) ? (array) $data : $data;

			return array(
				'success'    => false,
				'message'    => is_array( $data ) && isset( $data['message'] )
					? (string) $data['message']
					: sprintf( /* translators: %d: HTTP status code */ __( 'LearnDash returned HTTP %d.', 'devxpert-pro' ), $status ),
				'error_code' => is_array( $data ) && isset( $data['code'] )
					? (string) $data['code']
					: 'learndash_error',
			);
		}

		return array(
			'success' => true,
			'data'    => self::normalize( $result ),
		);
	}

	/**
	 * Recursively cast stdClass to array so downstream consumers see one shape (B14).
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function normalize( $value ) {
		if ( $value instanceof \WP_Post ) {
			$value = $value->to_array();
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::normalize( $item );
			}
		}
		return $value;
	}

	/**
	 * Shape a LearnDash post into the compact summary every `list-` ability returns.
	 *
	 * @param \WP_Post $post LearnDash post.
	 * @return array<string, mixed>
	 */
	public static function summarize_post( \WP_Post $post ): array {
		return array(
			'id'         => (int) $post->ID,
			'title'      => (string) $post->post_title,
			'slug'       => (string) $post->post_name,
			'status'     => (string) $post->post_status,
			'post_type'  => (string) $post->post_type,
			'author'     => (int) $post->post_author,
			'menu_order' => (int) $post->menu_order,
			'created'    => (string) $post->post_date_gmt,
			'modified'   => (string) $post->post_modified_gmt,
			'permalink'  => (string) get_permalink( $post ),
		);
	}

	/**
	 * Load a course's materialized steps object.
	 *
	 * The course → lesson → topic → quiz tree lives in the `ld_course_steps`
	 * post meta, maintained by this model. Reading or writing it through raw
	 * meta bypasses the rebuild/dirty bookkeeping, so every structure ability
	 * goes through the factory.
	 *
	 * @param int $course_id Course post id.
	 * @return \LDLMS_Course_Steps|null
	 */
	public static function course_steps( int $course_id ) {
		if ( ! class_exists( '\\LDLMS_Factory_Post' ) ) {
			return null;
		}

		$steps = \LDLMS_Factory_Post::course_steps( $course_id );

		if ( ! $steps instanceof \LDLMS_Course_Steps ) {
			return null;
		}

		$steps->load_steps();

		return $steps;
	}

	/**
	 * Remove a step id from anywhere in a nested steps tree.
	 *
	 * LearnDash ships `learndash_course_add_child_to_parent()` but no removal
	 * counterpart, so detaching means rewriting the tree. Recursive because a
	 * quiz can sit at course, lesson or topic level and a topic under any
	 * lesson.
	 *
	 * @param array<string, mixed> $steps  Steps tree, as returned by `get_steps()`.
	 * @param int                  $target Step post id to remove.
	 * @param bool                 $found  Set true when the target was located.
	 * @return array<string, mixed> The tree without the target.
	 */
	public static function prune_step( array $steps, int $target, bool &$found ): array {
		foreach ( $steps as $post_type => $children ) {
			if ( ! is_array( $children ) ) {
				continue;
			}

			if ( isset( $children[ $target ] ) ) {
				unset( $children[ $target ] );
				$found = true;
			}

			foreach ( $children as $child_id => $grandchildren ) {
				if ( is_array( $grandchildren ) && ! empty( $grandchildren ) ) {
					$children[ $child_id ] = self::prune_step( $grandchildren, $target, $found );
				}
			}

			$steps[ $post_type ] = $children;
		}

		return $steps;
	}

	/**
	 * Run the shared collection query behind every `list-` ability.
	 *
	 * Courses, lessons, topics, quizzes and questions differ only in post type
	 * and in which extra filters make sense, so the query itself lives here and
	 * each ability supplies its own schema, description and extra meta filters.
	 *
	 * @param string               $key     LearnDash post-type key.
	 * @param array<string, mixed> $input   Ability input.
	 * @param array<string, mixed> $extra   Extra WP_Query args to merge.
	 * @return array<string, mixed> House envelope.
	 */
	public static function list_posts( string $key, array $input, array $extra = array() ): array {
		$slug = self::post_type( $key );
		if ( '' === $slug ) {
			return self::missing_api_envelope( 'learndash_get_post_type_slug()' );
		}

		$per_page = (int) ( $input['per_page'] ?? 20 );
		$per_page = max( 1, min( 100, $per_page ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

		$args = array(
			'post_type'      => $slug,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'post_status'    => 'any',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$status = trim( (string) ( $input['status'] ?? '' ) );
		if ( '' !== $status ) {
			$args['post_status'] = $status;
		}

		$search = trim( (string) ( $input['search'] ?? '' ) );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		if ( ! empty( $input['author'] ) ) {
			$args['author'] = (int) $input['author'];
		}

		$orderby = trim( (string) ( $input['orderby'] ?? '' ) );
		if ( '' !== $orderby ) {
			$args['orderby'] = $orderby;
		}

		$order = strtoupper( trim( (string) ( $input['order'] ?? '' ) ) );
		if ( in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$args['order'] = $order;
		}

		$args = array_merge( $args, $extra );

		$query = new \WP_Query( $args );

		$rows = array();
		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$rows[] = self::summarize_post( $post );
			}
		}

		return self::success(
			array(
				'post_type'   => $slug,
				'items'       => $rows,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'page'        => $page,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Read a LearnDash post's full settings blob.
	 *
	 * Goes through `learndash_get_setting()` rather than the raw `_sfwd-*` meta
	 * so the per-type key prefix is stripped consistently.
	 *
	 * @param \WP_Post $post LearnDash post.
	 * @return array<string, mixed>
	 */
	public static function settings_of( \WP_Post $post ): array {
		if ( ! function_exists( 'learndash_get_setting' ) ) {
			return array();
		}
		$settings = \learndash_get_setting( $post );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Write a map of LearnDash settings onto a post.
	 *
	 * MUST be used instead of writing the `_sfwd-*` blob directly: roughly
	 * twenty keys are special-cased inside `learndash_update_setting()` and
	 * mirrored into separate top-level post meta (`course_id`, `_ld_price_type`,
	 * `_ld_certificate`, …). Writing the blob desyncs those mirrors.
	 *
	 * @param \WP_Post             $post     LearnDash post.
	 * @param array<string, mixed> $settings Setting key => value.
	 * @return string[] Keys that were written.
	 */
	public static function apply_settings( \WP_Post $post, array $settings ): array {
		if ( ! function_exists( 'learndash_update_setting' ) || empty( $settings ) ) {
			return array();
		}

		$written = array();
		foreach ( $settings as $setting => $value ) {
			$setting = (string) $setting;
			if ( '' === $setting ) {
				continue;
			}
			\learndash_update_setting( $post, $setting, $value );
			$written[] = $setting;
		}

		return $written;
	}

	/**
	 * Build the `wp_insert_post` / `wp_update_post` array from ability input.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function post_payload( array $input ): array {
		$payload = array();

		foreach ( array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'status'  => 'post_status',
			'slug'    => 'post_name',
		) as $in => $out ) {
			if ( ! array_key_exists( $in, $input ) ) {
				continue;
			}
			$payload[ $out ] = (string) $input[ $in ];
		}

		if ( ! empty( $input['author'] ) ) {
			$payload['post_author'] = (int) $input['author'];
		}

		if ( isset( $input['menu_order'] ) ) {
			$payload['menu_order'] = (int) $input['menu_order'];
		}

		return $payload;
	}

	/**
	 * Is the Elementor add-on installed and active?
	 */
	public static function has_elementor_plugin(): bool {
		return defined( 'LEARNDASH_ELEMENTOR_VERSION' );
	}

	/**
	 * Is the Elementor add-on usable?
	 *
	 * Also requires Elementor itself, since the widget classes extend
	 * Elementor's `Widget_Base` and cannot even be loaded without it.
	 */
	public static function has_elementor(): bool {
		return self::has_elementor_plugin()
			&& class_exists( '\\Elementor\\Plugin' );
	}

	/**
	 * The LearnDash Elementor widgets, as a frozen manifest.
	 *
	 * Enumerated rather than read from Elementor's widget manager because
	 * registration only happens inside the Elementor editor request, against a
	 * specific template context — so at ability-execute time the manager is
	 * either empty or holds a context-dependent subset. A manifest answers
	 * "what widgets exist" honestly in any request, and `elementor_widget_notes()`
	 * supplies the conditions that decide which are actually offered.
	 *
	 * `widget` is the Elementor `widgetType` written into `_elementor_data`.
	 * `shortcode` is what the widget renders through, which is where its
	 * parameters are documented.
	 *
	 * Source: `learndash-elementor/src/App/Widgets/` and its `Widgets::register()`.
	 *
	 * @var array<string, array{class: string, shortcode: string, label: string, gated: bool}>
	 */
	public const ELEMENTOR_WIDGETS = array(
		'ld-course-list'        => array(
			'class'     => 'Course_List',
			'shortcode' => 'ld_course_list',
			'label'     => 'Course List',
			'gated'     => false,
		),
		'ld-lesson-list'        => array(
			'class'     => 'Lesson_List',
			'shortcode' => 'ld_lesson_list',
			'label'     => 'Lesson List',
			'gated'     => false,
		),
		'ld-topic-list'         => array(
			'class'     => 'Topic_List',
			'shortcode' => 'ld_topic_list',
			'label'     => 'Topic List',
			'gated'     => false,
		),
		'ld-quiz-list'          => array(
			'class'     => 'Quiz_List',
			'shortcode' => 'ld_quiz_list',
			'label'     => 'Quiz List',
			'gated'     => false,
		),
		'ld-login'              => array(
			'class'     => 'Login',
			'shortcode' => 'learndash_login',
			'label'     => 'Login',
			'gated'     => false,
		),
		'ld-profile'            => array(
			'class'     => 'Profile',
			'shortcode' => 'ld_profile',
			'label'     => 'Profile',
			'gated'     => false,
		),
		'ld-course-content'     => array(
			'class'     => 'Course_Content',
			'shortcode' => 'course_content',
			'label'     => 'Course Content',
			'gated'     => true,
		),
		'ld-course-infobar'     => array(
			'class'     => 'Course_Infobar',
			'shortcode' => 'ld_course_infobar',
			'label'     => 'Course Info Bar',
			'gated'     => true,
		),
		'ld-course-certificate' => array(
			'class'     => 'Course_Certificate',
			'shortcode' => 'ld_course_certificate',
			'label'     => 'Course Certificate',
			'gated'     => true,
		),
		'ld-quiz'               => array(
			'class'     => 'Quiz',
			'shortcode' => 'ld_quiz',
			'label'     => 'Quiz',
			'gated'     => true,
		),
		'ld-course-progress'    => array(
			'class'     => 'Course_Progress',
			'shortcode' => 'learndash_course_progress',
			'label'     => 'Course Progress',
			'gated'     => true,
		),
		'ld-payment-buttons'    => array(
			'class'     => 'Payment_Buttons',
			'shortcode' => 'learndash_payment_buttons',
			'label'     => 'Payment Buttons',
			'gated'     => true,
		),
		'ld-video'              => array(
			'class'     => 'Video',
			'shortcode' => 'ld_video',
			'label'     => 'Video',
			'gated'     => true,
		),
	);

	/**
	 * Namespace the Elementor add-on's widget classes live under.
	 */
	public const ELEMENTOR_WIDGET_NAMESPACE = '\\LearnDash\\Elementor\\Widgets\\';

	/**
	 * The site-level conditions that decide whether any widget is offered.
	 *
	 * The theme condition is the one that surprises people:
	 * `Widgets::register()` returns early unless LD30 is the active theme, so
	 * on any other theme the LearnDash widget group is simply absent from the
	 * Elementor panel with no error anywhere.
	 *
	 * @return array<string, mixed>
	 */
	public static function elementor_widget_notes(): array {
		$ld30 = function_exists( 'learndash_is_active_theme' )
			? (bool) \learndash_is_active_theme( 'ld30' )
			: null;

		return array(
			'elementor_active'   => class_exists( '\\Elementor\\Plugin' ),
			'ld30_active_theme'  => $ld30,
			'widgets_registered' => true === $ld30,
			'note'               => true === $ld30
				? __( 'LD30 is the active LearnDash theme, so the widget group is offered in Elementor. Widgets marked context_gated additionally depend on which template type is being edited.', 'devxpert-pro' )
				: __( 'The LearnDash widget group is NOT offered in Elementor: Widgets::register() returns early unless LD30 is the active LearnDash theme. The widgets below still exist in the add-on, but nothing will register them until the theme is switched.', 'devxpert-pro' ),
		);
	}

	/**
	 * Read one widget's Elementor-control-to-shortcode-parameter map.
	 *
	 * The map is assigned in the widget's constructor rather than declared, so
	 * it can only be read from a live instance — which is why this needs
	 * Elementor loaded and returns null rather than guessing when it is not.
	 *
	 * @param string $widget Elementor widget type, e.g. `ld-course-list`.
	 * @return array<string, string>|null Control name => shortcode param, or null.
	 */
	public static function elementor_widget_params( string $widget ): ?array {
		if ( ! isset( self::ELEMENTOR_WIDGETS[ $widget ] ) || ! self::has_elementor() ) {
			return null;
		}

		$class = self::ELEMENTOR_WIDGET_NAMESPACE . self::ELEMENTOR_WIDGETS[ $widget ]['class'];

		if ( ! class_exists( $class ) ) {
			return null;
		}

		try {
			$instance   = new $class();
			$reflection = new \ReflectionObject( $instance );

			if ( ! $reflection->hasProperty( 'shortcode_params' ) ) {
				return null;
			}

			$property = $reflection->getProperty( 'shortcode_params' );
			$property->setAccessible( true );

			$params = $property->getValue( $instance );

			return is_array( $params ) ? array_map( 'strval', $params ) : null;
		} catch ( \Throwable $e ) {
			// Elementor's Widget_Base throws when constructed outside an editor
			// request on some versions. Reporting "unknown" beats failing the
			// whole ability, so the caller still gets the widget type and
			// shortcode it can work from.
			unset( $e );
			return null;
		}
	}

	/**
	 * Is the Notifications add-on installed and active?
	 *
	 * Registration-time probe. See `has_achievements_plugin()` for why the
	 * constant is tested alone here.
	 */
	public static function has_notifications_plugin(): bool {
		return defined( 'LEARNDASH_NOTIFICATIONS_VERSION' );
	}

	/**
	 * Is the Notifications add-on active AND booted?
	 */
	public static function has_notifications(): bool {
		return self::has_notifications_plugin()
			&& post_type_exists( self::NOTIFICATION_POST_TYPE );
	}

	/**
	 * Is the WooCommerce Integration add-on installed and active?
	 */
	public static function has_woocommerce_integration_plugin(): bool {
		return defined( 'LEARNDASH_WOOCOMMERCE_VERSION' );
	}

	/**
	 * Is the WooCommerce Integration add-on usable?
	 *
	 * Also requires WooCommerce itself: the integration is inert without it,
	 * and every ability in that tranche reads product posts.
	 */
	public static function has_woocommerce_integration(): bool {
		return self::has_woocommerce_integration_plugin()
			&& class_exists( '\\Learndash_WooCommerce' )
			&& class_exists( '\\WooCommerce' );
	}

	/**
	 * Is the Integrity add-on installed and active?
	 */
	public static function has_integrity_plugin(): bool {
		return defined( 'LEARNDASH_INTEGRITY_VERSION' );
	}

	/**
	 * Is the Integrity add-on active AND booted?
	 *
	 * Integrity carries the same `php_sapi_name() === 'cli'` early return as
	 * Achievements, so the class half of this probe is load-bearing.
	 */
	public static function has_integrity(): bool {
		return self::has_integrity_plugin()
			&& class_exists( '\\LearnDash\\Integrity\\Plugin' );
	}

	/**
	 * The Notifications add-on's post type.
	 */
	public const NOTIFICATION_POST_TYPE = 'ld-notification';

	/**
	 * Meta prefix every notification setting shares.
	 */
	public const NOTIFICATION_META_PREFIX = '_ld_notifications_';

	/**
	 * Events a notification can fire on.
	 *
	 * Hardcoded because the add-on has no accessor and no filter for this —
	 * unlike Achievements, whose trigger list is filterable and therefore read
	 * at runtime. Sourced from the trigger handling in
	 * `learndash-notifications/includes/post-type.php`.
	 *
	 * @var string[]
	 */
	public const NOTIFICATION_TRIGGERS = array(
		'enroll_course',
		'complete_course',
		'course_expires',
		'complete_lesson',
		'lesson_available',
		'complete_topic',
		'complete_quiz',
		'pass_quiz',
		'fail_quiz',
		'enroll_group',
		'upload_assignment',
		'approve_assignment',
		'essay_graded',
		'not_logged_in',
	);

	/**
	 * Product meta naming the courses a WooCommerce product grants.
	 */
	public const WC_RELATED_COURSE_META = '_related_course';

	/**
	 * Product meta naming the groups a WooCommerce product grants.
	 */
	public const WC_RELATED_GROUP_META = '_related_group';

	/**
	 * The Integrity add-on's settings option.
	 */
	public const INTEGRITY_OPTION = 'learndash_settings_ld_integrity';

	/**
	 * The root block that marks a certificate as a Certificate Builder template.
	 */
	public const CERTIFICATE_BLOCK = 'learndash/ld-certificate-builder';

	/**
	 * Is this certificate a Certificate Builder template rather than a legacy one?
	 *
	 * Decided by parsing the content, NOT by the `ld_certificate_builder_on`
	 * post meta. That flag only drives an admin column; every runtime path in
	 * the add-on checks `parse_blocks()[0]['blockName']`, and the two can
	 * disagree on a template converted outside the UI.
	 *
	 * Index 0 specifically — leading whitespace that parses to an empty block
	 * is enough to break the add-on's own detection too.
	 *
	 * @param \WP_Post $post Certificate post.
	 * @return bool
	 */
	public static function is_builder_certificate( \WP_Post $post ): bool {
		$blocks = parse_blocks( (string) $post->post_content );

		return isset( $blocks[0]['blockName'] ) && self::CERTIFICATE_BLOCK === $blocks[0]['blockName'];
	}

	/**
	 * The root builder block's attributes for a certificate.
	 *
	 * @param \WP_Post $post Certificate post.
	 * @return array<string, mixed>
	 */
	public static function certificate_attributes( \WP_Post $post ): array {
		$blocks = parse_blocks( (string) $post->post_content );

		if ( ! isset( $blocks[0]['blockName'] ) || self::CERTIFICATE_BLOCK !== $blocks[0]['blockName'] ) {
			return array();
		}

		return isset( $blocks[0]['attrs'] ) && is_array( $blocks[0]['attrs'] ) ? $blocks[0]['attrs'] : array();
	}

	/**
	 * Which courses, quizzes and groups reference a certificate template.
	 *
	 * Deleting a template that is still referenced leaves dangling
	 * `_ld_certificate` meta and silently removes the certificate link for
	 * every learner on those courses, so this is worth surfacing on reads and
	 * checking before a delete.
	 *
	 * @param int $certificate_id Certificate post id.
	 * @return array<string, array<int, int>>
	 */
	public static function certificate_used_by( int $certificate_id ): array {
		$used = array(
			'courses' => array(),
			'quizzes' => array(),
			'groups'  => array(),
		);

		if ( ! function_exists( 'learndash_certificate_get_used_by' ) ) {
			return $used;
		}

		foreach ( array(
			'courses' => 'course',
			'quizzes' => 'quiz',
			'groups'  => 'group',
		) as $bucket => $key ) {
			$slug = self::post_type( $key );
			if ( '' === $slug ) {
				continue;
			}

			$used[ $bucket ] = array_values(
				array_map( 'intval', (array) \learndash_certificate_get_used_by( $certificate_id, $slug ) )
			);
		}

		return $used;
	}

	/**
	 * The Achievements add-on's definition post type.
	 *
	 * A literal because the add-on registers it directly with no filter and no
	 * accessor, unlike LearnDash core's slug map.
	 */
	public const ACHIEVEMENT_POST_TYPE = 'ld-achievement';

	/**
	 * The five scope keys every achievement definition carries.
	 *
	 * All five must be written on every save. `''` means "not applicable" and
	 * `'all'` is the wildcard; a stale non-empty value left over from a previous
	 * trigger makes the add-on skip the achievement, so it silently never fires.
	 *
	 * @var string[]
	 */
	public const ACHIEVEMENT_SCOPE_KEYS = array( 'group_id', 'course_id', 'lesson_id', 'topic_id', 'quiz_id' );

	/**
	 * The course or group ids a WooCommerce product grants.
	 *
	 * The meta is a serialized array whose members arrive as strings, and on
	 * products linked through the admin UI it can contain empty entries — so
	 * the values are cast and filtered rather than returned raw.
	 *
	 * @param int    $product_id Product post id.
	 * @param string $meta_key   Either WC_RELATED_COURSE_META or WC_RELATED_GROUP_META.
	 * @return array<int, int>
	 */
	public static function product_grants( int $product_id, string $meta_key ): array {
		$raw = get_post_meta( $product_id, $meta_key, true );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$ids = array_map( 'intval', array_values( $raw ) );

		return array_values(
			array_unique(
				array_filter(
					$ids,
					static function ( $id ) {
						return $id > 0;
					}
				)
			)
		);
	}

	/**
	 * Compact notification summary.
	 *
	 * Reports the scope ids alongside the trigger because a notification scoped
	 * to a course that has since been deleted still looks active in wp-admin
	 * and simply never sends.
	 *
	 * @param \WP_Post $post Notification post.
	 * @return array<string, mixed>
	 */
	public static function summarize_notification( \WP_Post $post ): array {
		$id     = (int) $post->ID;
		$prefix = self::NOTIFICATION_META_PREFIX;

		$scope = array();
		foreach ( array( 'course_id', 'lesson_id', 'topic_id', 'quiz_id', 'group_id' ) as $key ) {
			$scope[ $key ] = get_post_meta( $id, $prefix . $key, true );
		}

		return array(
			'id'             => $id,
			'title'          => (string) $post->post_title,
			'status'         => (string) $post->post_status,
			'trigger'        => (string) get_post_meta( $id, $prefix . 'trigger', true ),
			'recipient'      => get_post_meta( $id, $prefix . 'recipient', true ),
			'delay'          => (int) get_post_meta( $id, $prefix . 'delay', true ),
			'delay_unit'     => (string) get_post_meta( $id, $prefix . 'delay_unit', true ),
			'send_only_once' => (string) get_post_meta( $id, $prefix . 'send_only_once', true ),
			'bcc'            => (string) get_post_meta( $id, $prefix . 'bcc', true ),
			'scope'          => $scope,
		);
	}

	/**
	 * Compact achievement summary, including how many times it has been awarded.
	 *
	 * @param \WP_Post $post Achievement definition.
	 * @return array<string, mixed>
	 */
	public static function summarize_achievement( \WP_Post $post ): array {
		$id = (int) $post->ID;

		$awarded = null;
		if ( class_exists( '\\LearnDash\\Achievements\\Achievement' ) ) {
			$awarded = (int) \LearnDash\Achievements\Achievement::get_occurrences( $id );
		}

		$scope = array();
		foreach ( self::ACHIEVEMENT_SCOPE_KEYS as $key ) {
			$scope[ $key ] = get_post_meta( $id, $key, true );
		}

		return array(
			'id'            => $id,
			'title'         => (string) $post->post_title,
			'status'        => (string) $post->post_status,
			'trigger'       => (string) get_post_meta( $id, 'trigger', true ),
			'points'        => (int) get_post_meta( $id, 'points', true ),
			'occurrences'   => (int) get_post_meta( $id, 'occurrences', true ),
			'image'         => (string) get_post_meta( $id, 'image', true ),
			'message'       => (string) get_post_meta( $id, 'achievement_message', true ),
			'scope'         => $scope,
			'times_awarded' => $awarded,
		);
	}

	/**
	 * Every trigger key the Achievements add-on recognises, flattened.
	 *
	 * `Achievement::get_triggers()` returns a two-level array keyed by category
	 * and is filterable, so it is read at runtime rather than hardcoded.
	 *
	 * @return array<string, string> key => label
	 */
	public static function achievement_triggers(): array {
		if ( ! class_exists( '\\LearnDash\\Achievements\\Achievement' ) ) {
			return array();
		}

		$flat = array();
		foreach ( (array) \LearnDash\Achievements\Achievement::get_triggers() as $group ) {
			if ( is_array( $group ) ) {
				foreach ( $group as $key => $label ) {
					$flat[ (string) $key ] = (string) $label;
				}
			}
		}

		return $flat;
	}

	/**
	 * Drop the template cache the Achievements add-on never invalidates itself.
	 *
	 * `Achievement::get_templates_by_trigger()` memoises its lookup in the
	 * object cache and nothing clears it on save, so a newly created or
	 * retriggered achievement simply never fires until something else flushes
	 * the cache. Every write path has to do this.
	 *
	 * @param string ...$triggers Trigger keys whose caches to drop.
	 * @return void
	 */
	public static function flush_achievement_cache( string ...$triggers ): void {
		foreach ( array_unique( array_filter( $triggers ) ) as $trigger ) {
			wp_cache_delete( 'achievement_templates_' . $trigger, 'learndash_achievements' );
		}
	}

	/**
	 * Merge additions and removals into an existing id list.
	 *
	 * LearnDash offers only whole-list setters for group leaders and a group's
	 * courses — `learndash_set_groups_administrators()` and
	 * `learndash_set_group_enrolled_courses()` — and passing a partial array to
	 * either silently drops everyone omitted. The safe use is always read the
	 * current list, merge, write the result back; this is that merge, kept in
	 * one place so no ability has to get it right again.
	 *
	 * @param array<int, mixed> $current Existing ids.
	 * @param array<int, mixed> $add     Ids to add.
	 * @param array<int, mixed> $remove  Ids to remove.
	 * @return array<int, int> The merged list, deduplicated and re-indexed.
	 */
	public static function merge_ids( array $current, array $add, array $remove ): array {
		$ids = array_map( 'intval', array_values( $current ) );

		foreach ( array_map( 'intval', array_values( $add ) ) as $id ) {
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		$drop = array_map( 'intval', array_values( $remove ) );
		if ( ! empty( $drop ) ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) use ( $drop ) {
						return ! in_array( (int) $id, $drop, true );
					}
				)
			);
		}

		return array_values( array_unique( array_filter( $ids, static fn( $id ) => $id > 0 ) ) );
	}

	/**
	 * Read `add` / `remove` id arrays out of ability input.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{0: array<int, int>, 1: array<int, int>}
	 */
	public static function add_remove( array $input ): array {
		$add    = array_map( 'intval', (array) ( $input['add'] ?? array() ) );
		$remove = array_map( 'intval', (array) ( $input['remove'] ?? array() ) );

		return array( $add, $remove );
	}

	/**
	 * Resolve a list of user references into ids, reporting any that miss.
	 *
	 * @param array<int, mixed> $refs User ids, logins or emails.
	 * @return array{0: array<int, int>, 1: array<int, string>} Resolved ids, unresolved refs.
	 */
	public static function resolve_users( array $refs ): array {
		$ids     = array();
		$missing = array();

		foreach ( $refs as $ref ) {
			$user = self::resolve_user( $ref );
			if ( null === $user ) {
				$missing[] = (string) ( is_scalar( $ref ) ? $ref : '(non-scalar)' );
				continue;
			}
			$ids[] = (int) $user->ID;
		}

		return array( array_values( array_unique( $ids ) ), $missing );
	}

	/**
	 * Resolve a user from an id, login or email address.
	 *
	 * Every enrolment and progress ability names a learner, and an agent is far
	 * more likely to hold an email than a numeric id, so all three are accepted.
	 *
	 * @param mixed $user User id, login or email.
	 * @return \WP_User|null
	 */
	public static function resolve_user( $user ): ?\WP_User {
		if ( $user instanceof \WP_User ) {
			return $user->exists() ? $user : null;
		}

		if ( is_numeric( $user ) ) {
			$found = get_user_by( 'id', (int) $user );
			return $found instanceof \WP_User ? $found : null;
		}

		$user = trim( (string) $user );
		if ( '' === $user ) {
			return null;
		}

		$found = is_email( $user )
			? get_user_by( 'email', $user )
			: get_user_by( 'login', $user );

		return $found instanceof \WP_User ? $found : null;
	}

	/**
	 * Read a `user` input field and turn a miss into an error envelope.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @param string               $field Input key holding the user reference.
	 * @return array{0: \WP_User|null, 1: array<string, mixed>|null}
	 */
	public static function require_user( array $input, string $field = 'user' ): array {
		$raw  = $input[ $field ] ?? '';
		$user = self::resolve_user( $raw );

		if ( null === $user ) {
			return array(
				null,
				self::failure(
					sprintf(
						/* translators: %s: the submitted user reference */
						__( 'No WordPress user matches %s. Pass a user id, login or email address.', 'devxpert-pro' ),
						'' === trim( (string) $raw ) ? '(empty)' : '"' . (string) $raw . '"'
					),
					'learndash_user_not_found'
				),
			);
		}

		return array( $user, null );
	}

	/**
	 * Compact user summary returned by the enrolment and progress abilities.
	 *
	 * @param \WP_User $user User.
	 * @return array<string, mixed>
	 */
	public static function summarize_user( \WP_User $user ): array {
		return array(
			'id'           => (int) $user->ID,
			'login'        => (string) $user->user_login,
			'email'        => (string) $user->user_email,
			'display_name' => (string) $user->display_name,
		);
	}

	/**
	 * Load a course or group as a `Product`, the 5.x enrolment entry point.
	 *
	 * `Product` wraps both post types and dispatches `enroll()` / `unenroll()`
	 * to the right underlying function, firing the documented
	 * `learndash_model_product_user_enrolled` filters on the way. Calling
	 * `ld_update_course_access()` directly would skip those.
	 *
	 * @param int $post_id Course or group post id.
	 * @return \LearnDash\Core\Models\Product|null
	 */
	public static function product( int $post_id ) {
		if ( $post_id <= 0 || ! class_exists( '\\LearnDash\\Core\\Models\\Product' ) ) {
			return null;
		}

		$product = \LearnDash\Core\Models\Product::find( $post_id );

		return $product instanceof \LearnDash\Core\Models\Product ? $product : null;
	}

	/**
	 * Canned envelope for when the Product model is unavailable.
	 *
	 * @return array<string, mixed>
	 */
	public static function product_unavailable_envelope( int $post_id ): array {
		return self::failure(
			sprintf(
				/* translators: %d: course or group post id */
				__( 'LearnDash could not load %d as an enrollable product. It must be a published course or group.', 'devxpert-pro' ),
				$post_id
			),
			'learndash_product_unavailable'
		);
	}

	/**
	 * Confirm a destructive ability's guardrail against a user's email address.
	 *
	 * The enrolment and progress abilities name a learner rather than a record,
	 * so the guardrail is the learner's email — resolved server-side and
	 * compared case-insensitively, the same contract as `confirm_title` (D18).
	 *
	 * @param string   $submitted Caller-supplied confirmation.
	 * @param \WP_User $user      The resolved target user.
	 * @return array<string, mixed>|null Error envelope on mismatch.
	 */
	public static function confirm_user_email( string $submitted, \WP_User $user ): ?array {
		$submitted = trim( $submitted );
		$actual    = trim( (string) $user->user_email );

		if ( '' === $submitted ) {
			return self::failure(
				__( "A confirm_user_email matching the target learner's email address is required for this destructive ability.", 'devxpert-pro' ),
				'invalid_delete_input'
			);
		}

		if ( 0 !== strcasecmp( $submitted, $actual ) ) {
			return self::failure(
				sprintf(
					/* translators: 1: submitted email, 2: the user's actual email */
					__( 'confirm_user_email %1$s does not match user %2$s. Nothing was changed.', 'devxpert-pro' ),
					'"' . $submitted . '"',
					'"' . $actual . '"'
				),
				'delete_guardrail_mismatch'
			);
		}

		return null;
	}

	/**
	 * Build the WP_Query extras that scope a step listing to one course.
	 *
	 * Lessons, topics and quizzes all carry a `course_id` post meta naming their
	 * primary course, so one helper covers all three.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed> Extra WP_Query args, empty when unfiltered.
	 */
	public static function course_filter( array $input ): array {
		$course_id = (int) ( $input['course_id'] ?? 0 );

		if ( $course_id <= 0 ) {
			return array();
		}

		return array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Scoping a step list to one course is the point of the filter.
				array(
					'key'     => 'course_id',
					'value'   => $course_id,
					'compare' => '=',
				),
			),
		);
	}

	/**
	 * Shared create/update flow behind every `manage-` ability for a plain
	 * LearnDash CPT.
	 *
	 * Courses, lessons, topics and quizzes are all "a post plus a settings
	 * blob", differing only in post type and in which setting keys are worth
	 * documenting. The mechanics live here; each ability still owns its own
	 * schema and description, because those are what the agent actually reads.
	 *
	 * Questions are deliberately NOT routed through this — they are dual-stored
	 * in a ProQuiz table as well as a post, and a bare `wp_insert_post()` there
	 * produces a question that shows in the admin list but cannot be answered.
	 *
	 * @param string               $key   LearnDash post-type key.
	 * @param string               $label Human label for error messages.
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed> House envelope.
	 */
	public static function manage_post( string $key, string $label, array $input ): array {
		$action = trim( (string) ( $input['action'] ?? '' ) );

		if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
			return self::failure(
				__( 'action must be either "create" or "update".', 'devxpert-pro' ),
				'learndash_invalid_action'
			);
		}

		$slug = self::post_type( $key );
		if ( '' === $slug ) {
			return self::missing_api_envelope( 'learndash_get_post_type_slug()' );
		}

		$id_field = $key . '_id';
		$payload  = self::post_payload( $input );

		if ( 'create' === $action ) {
			if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
				return self::failure(
					sprintf(
						/* translators: %s: LearnDash entity label */
						__( 'A non-empty title is required to create a %s.', 'devxpert-pro' ),
						$label
					),
					'learndash_missing_title'
				);
			}

			$payload['post_type']   = $slug;
			$payload['post_status'] = $payload['post_status'] ?? 'draft';

			$post_id = wp_insert_post( $payload, true );
		} else {
			$post_id  = (int) ( $input[ $id_field ] ?? 0 );
			$existing = self::resolve_post( $post_id, $key );

			if ( null === $existing ) {
				return self::not_found_envelope( $label, $post_id );
			}

			if ( empty( $payload ) && empty( $input['settings'] ) ) {
				return self::failure(
					__( 'Nothing to update — supply at least one post field or a settings object.', 'devxpert-pro' ),
					'learndash_empty_update'
				);
			}

			if ( ! empty( $payload ) ) {
				$payload['ID'] = $post_id;
				$post_id       = wp_update_post( $payload, true );
			}
		}

		if ( is_wp_error( $post_id ) ) {
			return self::to_envelope( $post_id );
		}

		$post = self::resolve_post( (int) $post_id, $key );

		if ( null === $post ) {
			return self::failure(
				sprintf(
					/* translators: %s: LearnDash entity label */
					__( 'The %s was written but could not be read back. Check the WordPress debug log.', 'devxpert-pro' ),
					$label
				),
				'learndash_write_readback_failed'
			);
		}

		$written = array();
		if ( ! empty( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$written = self::apply_settings( $post, $input['settings'] );
		}

		return self::success(
			array(
				'action'           => $action,
				$key               => self::summarize_post( $post ),
				'settings_written' => $written,
				'settings'         => self::settings_of( $post ),
			)
		);
	}

	/**
	 * Shared destructive-delete flow for a plain LearnDash CPT.
	 *
	 * Resolves `confirm_title` against the live record before touching
	 * anything, then trashes (default) or permanently deletes.
	 *
	 * Deliberately does NOT detach the step from any course first. A step
	 * belonging to a course is a relationship the caller should sever
	 * explicitly with detach-step if that is what they meant; deleting the post
	 * out from under the outline is the caller's stated intent here, and the
	 * response reports which courses were left pointing at nothing.
	 *
	 * @param string               $key   LearnDash post-type key.
	 * @param string               $label Human label for messages.
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed> House envelope.
	 */
	public static function delete_post_flow( string $key, string $label, array $input ): array {
		$id_field = $key . '_id';
		$post_id  = (int) ( $input[ $id_field ] ?? 0 );
		$post     = self::resolve_post( $post_id, $key );

		if ( null === $post ) {
			return self::not_found_envelope( $label, $post_id );
		}

		$mismatch = self::confirm_title(
			(string) ( $input['confirm_title'] ?? '' ),
			(string) $post->post_title
		);
		if ( null !== $mismatch ) {
			return $mismatch;
		}

		$courses = array();
		if ( function_exists( 'learndash_get_courses_for_step' ) ) {
			$courses = array_values( array_map( 'intval', array_keys( (array) \learndash_get_courses_for_step( $post_id, true ) ) ) );
		}

		$force = ! empty( $input['force'] );
		$title = (string) $post->post_title;

		$deleted = $force
			? wp_delete_post( $post_id, true )
			: wp_trash_post( $post_id );

		if ( ! $deleted ) {
			return self::failure(
				sprintf(
					/* translators: %s: LearnDash entity label */
					__( 'WordPress refused to delete the %s. It may already be gone, or a plugin blocked the deletion.', 'devxpert-pro' ),
					$label
				),
				'learndash_delete_failed'
			);
		}

		foreach ( $courses as $course_id ) {
			if ( function_exists( 'learndash_course_set_steps_dirty' ) ) {
				\learndash_course_set_steps_dirty( $course_id );
			}
		}

		return self::success(
			array(
				$id_field          => $post_id,
				'title'            => $title,
				'permanent'        => $force,
				'courses_affected' => $courses,
			)
		);
	}

	/**
	 * Confirm a destructive ability's guardrail against the live record title.
	 *
	 * Resolved server-side at execute time and compared case-insensitively, so
	 * an agent must have actually read the record before it can delete it
	 * (D18). Returns null when the guardrail passes.
	 *
	 * @param string $submitted Caller-supplied confirmation string.
	 * @param string $actual    The record's current title.
	 * @return array<string, mixed>|null Error envelope on mismatch.
	 */
	public static function confirm_title( string $submitted, string $actual ): ?array {
		$submitted = trim( $submitted );

		if ( '' === $submitted ) {
			return self::failure(
				__( 'A confirm_title matching the record\'s current title is required for this destructive ability.', 'devxpert-pro' ),
				'invalid_delete_input'
			);
		}

		if ( 0 !== strcasecmp( $submitted, trim( $actual ) ) ) {
			return self::failure(
				sprintf(
					/* translators: 1: submitted confirmation, 2: the record's actual title */
					__( 'confirm_title %1$s does not match the record\'s current title %2$s. Nothing was deleted.', 'devxpert-pro' ),
					'"' . $submitted . '"',
					'"' . $actual . '"'
				),
				'delete_guardrail_mismatch'
			);
		}

		return null;
	}

	/**
	 * Resolve a configurable `ldlms/v2` route base from LearnDash settings.
	 *
	 * The bases are admin-renameable, so anything dispatched through REST must
	 * resolve rather than hardcode. Falls back to the supplied default.
	 *
	 * @param string $setting_key LearnDash setting key, e.g. `courses_v2`.
	 * @param string $fallback    Default base when the setting is unreadable.
	 * @return string
	 */
	public static function rest_base( string $setting_key, string $fallback ): string {
		if ( ! class_exists( '\\LearnDash_Settings_Section' ) ) {
			return $fallback;
		}
		$value = \LearnDash_Settings_Section::get_section_setting(
			'LearnDash_Settings_Section_General_REST_API',
			$setting_key
		);
		$value = is_string( $value ) ? trim( $value ) : '';
		return '' === $value ? $fallback : $value;
	}

	/**
	 * Is LearnDash's `ldlms` REST namespace switched on?
	 *
	 * Only the question writes depend on this. Everything else in the suite
	 * calls PHP directly precisely so this switch cannot take it down.
	 */
	public static function is_rest_enabled(): bool {
		if ( ! class_exists( '\\LearnDash_REST_API' ) || ! method_exists( '\\LearnDash_REST_API', 'enabled' ) ) {
			return false;
		}
		return (bool) \LearnDash_REST_API::enabled();
	}

	/**
	 * Canned envelope for when a REST-backed ability finds the API switched off.
	 *
	 * @return array<string, mixed>
	 */
	public static function rest_disabled_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( "This ability writes through LearnDash's own REST controller so the question's ProQuiz record stays in sync, but LearnDash's REST API is disabled. Enable it under LearnDash → Settings → REST API, or create the question in wp-admin.", 'devxpert-pro' ),
			'error_code' => 'learndash_rest_disabled',
		);
	}

	/**
	 * The configured `ldlms/v2` route base for questions.
	 *
	 * Resolved from settings because the bases are admin-renameable.
	 */
	public static function questions_rest_base(): string {
		return self::rest_base( 'questions_v2', self::post_type( 'question' ) );
	}

	/**
	 * Dispatch a request against a LearnDash REST route via `rest_do_request()`.
	 *
	 * Reserved for the narrow cases where a V2 controller does real work we
	 * would otherwise reimplement — quiz statistics and form entries. Everything
	 * else in this suite calls LearnDash's PHP functions directly, because the
	 * `ldlms` namespace has an admin kill-switch that would take the whole
	 * suite down with it.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Path relative to the namespace — no leading slash.
	 * @param array<string, mixed> $params Query / body params.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function dispatch_rest( string $method, string $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, '/' . self::REST_NAMESPACE . '/' . ltrim( $route, '/' ) );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		if ( 'GET' !== strtoupper( $method ) && ! empty( $params ) ) {
			$request->set_body( (string) wp_json_encode( $params ) );
			$request->set_header( 'Content-Type', 'application/json' );
		}

		return rest_do_request( $request );
	}
}
