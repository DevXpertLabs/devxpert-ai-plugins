<?php
/**
 * PHPStan bootstrap.
 *
 * NOT the plugin bootstrap. `devxpert-mcp.php` opens with
 * `if ( ! defined( 'WPINC' ) ) { die; }`, so listing it under `bootstrapFiles`
 * exits the process before analysis begins — PHPStan then reports success
 * having examined zero files, which is what it did for this project's entire
 * history until 2026-10-07 (F095 T085). Two dangling class references and a
 * fatal on `/authorize` shipped with the gate green.
 *
 * This file defines only what the analysed code reads at parse time. It must
 * never require the plugin.
 *
 * @package Devxpert_MCP
 */

declare( strict_types = 1 );

// Guarded: the WordPress stubs extension defines some of these itself, and a
// redeclaration warning is fatal to PHPStan's child processes.
defined( 'WPINC' ) || define( 'WPINC', 'wp-includes' );
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );

defined( 'DEVXPERT_MCP_VERSION' ) || define( 'DEVXPERT_MCP_VERSION', '0.4.0' );
defined( 'DEVXPERT_MCP_PLUGIN_FILE' ) || define( 'DEVXPERT_MCP_PLUGIN_FILE', __DIR__ . '/devxpert-mcp.php' );
defined( 'DEVXPERT_MCP_PLUGIN_PATH' ) || define( 'DEVXPERT_MCP_PLUGIN_PATH', __DIR__ . '/' );
defined( 'DEVXPERT_MCP_PLUGIN_URL' ) || define( 'DEVXPERT_MCP_PLUGIN_URL', 'https://example.test/wp-content/plugins/devxpert-mcp/' );
defined( 'DEVXPERT_MCP_PLUGIN_BASENAME' ) || define( 'DEVXPERT_MCP_PLUGIN_BASENAME', 'devxpert-mcp/devxpert-mcp.php' );
defined( 'DEVXPERT_MCP_PLUGIN_NAME_SLUG' ) || define( 'DEVXPERT_MCP_PLUGIN_NAME_SLUG', 'devxpert-mcp' );

// wp-config constants the analysed code reads. Values are irrelevant to
// static analysis; only their existence is.
defined( 'DB_NAME' ) || define( 'DB_NAME', 'wordpress' );
