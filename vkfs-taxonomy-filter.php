<?php
/**
 * Plugin Name: VKFS Taxonomy Filter
 * Description: VK Filter Search Pro の拡張プラグイン。タクソノミーブロックで除外するタームを指定できるようにします。
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author:  NExT-Season
 * Author URI:  https://next-season.net
 * Text Domain: vkfs-taxonomy-filter
 * License: GPL 2.0 or Later
 *
 * @package VKFS Taxonomy Filter
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'VKFS_TF_PLUGIN_ROOT_PATH' ) ) {
	define( 'VKFS_TF_PLUGIN_ROOT_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'VKFS_TF_PLUGIN_ROOT_URL' ) ) {
	define( 'VKFS_TF_PLUGIN_ROOT_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! class_exists( 'VKFS_Taxonomy_Filter' ) ) {
	require_once VKFS_TF_PLUGIN_ROOT_PATH . 'inc/class-vkfs-taxonomy-filter.php';
	new VKFS_Taxonomy_Filter();
}
