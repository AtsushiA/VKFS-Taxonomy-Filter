<?php
/**
 * VKFS Taxonomy Filter Main Class
 *
 * @package VKFS Taxonomy Filter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VKFS_Taxonomy_Filter
 */
class VKFS_Taxonomy_Filter {

	/**
	 * 現在レンダリング中のブロックで除外するタームID
	 *
	 * @var array|null
	 */
	private static $excluded_term_ids = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Initialize
	 */
	public function init() {
		// VK Filter Search (Pro) が有効な場合のみ動作する.
		if ( ! class_exists( 'VK_Filter_Search' ) ) {
			return;
		}

		// PHP 側のブロックスキーマに excludedTermIds 属性を追加する.
		// ServerSideRender が REST API 経由で属性を送る際に「無効なパラメータ」エラーを防ぐ.
		add_filter( 'block_type_metadata_settings', array( $this, 'register_block_attribute' ), 10, 2 );

		// エディター用スクリプトのエンキュー.
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );

		// REST API エンドポイント登録.
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// ブロックのレンダリング前後のフック.
		add_filter( 'pre_render_block', array( $this, 'pre_render_block' ), 10, 2 );
		add_filter( 'render_block', array( $this, 'render_block' ), 10, 2 );
	}

	/**
	 * PHP 側のブロックスキーマに excludedTermIds 属性を追加する
	 *
	 * @param array $settings ブロックタイプの設定.
	 * @param array $metadata block.json のメタデータ.
	 * @return array
	 */
	public function register_block_attribute( $settings, $metadata ) {
		if ( 'vk-filter-search-pro/taxonomy-search-pro' !== $metadata['name'] ) {
			return $settings;
		}

		if ( ! isset( $settings['attributes'] ) ) {
			$settings['attributes'] = array();
		}

		$settings['attributes']['excludedTermIds'] = array(
			'type'    => 'array',
			'default' => array(),
			'items'   => array( 'type' => 'number' ),
		);

		return $settings;
	}

	/**
	 * エディター用スクリプトのエンキュー
	 */
	public function enqueue_editor_assets() {
		$asset_file = VKFS_TF_PLUGIN_ROOT_PATH . 'build/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = include $asset_file;

		wp_enqueue_script(
			'vkfs-taxonomy-filter',
			VKFS_TF_PLUGIN_ROOT_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}

	/**
	 * REST API ルートの登録
	 */
	public function register_rest_routes() {
		register_rest_route(
			'vkfs-taxonomy-filter/v1',
			'/terms/(?P<taxonomy>[a-zA-Z0-9_\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_terms_for_taxonomy' ),
				'permission_callback' => array( $this, 'get_terms_permissions_check' ),
				'args'                => array(
					'taxonomy' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $taxonomy ) {
							return taxonomy_exists( sanitize_key( $taxonomy ) );
						},
					),
				),
			)
		);
	}

	/**
	 * タームリスト取得 API の権限チェック
	 *
	 * 管理画面に表示されるタクソノミー（show_ui）で、かつ現在のユーザーが
	 * タームを割り当てられる（assign_terms）場合のみ許可する。
	 * 非公開・内部用タクソノミー（nav_menu など）のターム名が
	 * 投稿者権限のユーザーに漏れるのを防ぐ。
	 *
	 * @param WP_REST_Request $request REST リクエスト.
	 * @return bool
	 */
	public function get_terms_permissions_check( $request ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		$taxonomy_object = get_taxonomy( sanitize_key( (string) $request['taxonomy'] ) );
		if ( ! $taxonomy_object || empty( $taxonomy_object->show_ui ) ) {
			return false;
		}

		return current_user_can( $taxonomy_object->cap->assign_terms );
	}

	/**
	 * タクソノミーのタームリストを返す REST API コールバック
	 *
	 * @param WP_REST_Request $request REST リクエスト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_terms_for_taxonomy( $request ) {
		$taxonomy = $request['taxonomy'];

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 500,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return new WP_Error(
				'terms_error',
				$terms->get_error_message(),
				array( 'status' => 500 )
			);
		}

		$result = array_map(
			function ( $term ) {
				return array(
					'id'   => $term->term_id,
					'name' => $term->name,
				);
			},
			$terms
		);

		return rest_ensure_response( $result );
	}

	/**
	 * ブロックのレンダリング前処理
	 * 除外タームIDをスタティックプロパティにセットし、フィルターを追加する
	 *
	 * @param string|null $pre_render レンダリング前の値.
	 * @param array       $block      ブロックデータ.
	 * @return string|null
	 */
	public function pre_render_block( $pre_render, $block ) {
		if ( 'vk-filter-search-pro/taxonomy-search-pro' !== $block['blockName'] ) {
			return $pre_render;
		}

		$excluded_term_ids = ( ! empty( $block['attrs']['excludedTermIds'] ) && is_array( $block['attrs']['excludedTermIds'] ) )
			? array_values(
				array_filter(
					array_map( 'intval', array_filter( $block['attrs']['excludedTermIds'], 'is_scalar' ) ),
					function ( $term_id ) {
						return $term_id > 0;
					}
				)
			)
			: array();

		if ( ! empty( $excluded_term_ids ) ) {
			self::$excluded_term_ids = $excluded_term_ids;
			add_filter( 'vkfs_taxonomy_custom_setting', array( $this, 'add_excluded_terms' ), 10, 1 );
		}

		return $pre_render;
	}

	/**
	 * ブロックのレンダリング後処理
	 * 除外タームフィルターを削除してリセットする
	 *
	 * @param string $block_content レンダリングされたブロック HTML.
	 * @param array  $block         ブロックデータ.
	 * @return string
	 */
	public function render_block( $block_content, $block ) {
		if ( 'vk-filter-search-pro/taxonomy-search-pro' !== $block['blockName'] ) {
			return $block_content;
		}

		remove_filter( 'vkfs_taxonomy_custom_setting', array( $this, 'add_excluded_terms' ), 10 );
		self::$excluded_term_ids = null;

		return $block_content;
	}

	/**
	 * Add excluded term IDs to the vkfs_taxonomy_custom_setting filter args.
	 *
	 * @param array $custom_args get_terms に渡す引数.
	 * @return array
	 */
	public function add_excluded_terms( $custom_args ) {
		if ( ! empty( self::$excluded_term_ids ) ) {
			$custom_args['exclude'] = self::$excluded_term_ids;
		}
		return $custom_args;
	}
}
