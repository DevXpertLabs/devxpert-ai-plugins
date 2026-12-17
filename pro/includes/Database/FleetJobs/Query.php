<?php
/**
 * BerlinDB Query for fan-out jobs.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobs
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Queries `{prefix}devxpert_pro_fleet_jobs`.
 */
class Query extends \BerlinDB\Database\Kern\Query {

	/**
	 * Table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_name = 'devxpert_pro_fleet_jobs';

	/**
	 * Table alias.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_alias = 'apfj';

	/**
	 * Schema class for this query.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_schema = Schema::class;

	/**
	 * Singular item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name = 'fleet_job';

	/**
	 * Plural item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name_plural = 'fleet_jobs';

	/**
	 * Row class for results.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_shape = Row::class;

	/**
	 * Object-cache group.
	 *
	 * Declared rather than left to BerlinDB's empty-string default, which
	 * would name the per-column group `-by-job_key` and collide with any
	 * other table that did the same.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $cache_group = 'devxpert_pro_fleet_jobs';
}
