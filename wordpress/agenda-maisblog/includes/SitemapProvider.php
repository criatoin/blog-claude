<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/** Provider do sitemap do núcleo com as páginas virtuais da agenda. */
final class SitemapProvider extends \WP_Sitemaps_Provider {
	public function __construct() {
		$this->name        = 'agenda';
		$this->object_type = 'agenda';
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		$lista = [];
		foreach ( Sitemap::entradas() as $e ) {
			$item = [ 'loc' => $e['loc'] ];
			if ( '' !== $e['lastmod'] ) {
				$item['lastmod'] = $e['lastmod'];
			}
			$lista[] = $item;
		}
		return 1 === (int) $page_num ? $lista : [];
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return 1;
	}
}
