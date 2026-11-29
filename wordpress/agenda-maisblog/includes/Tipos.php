<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Tipos {

	/** slug => nome */
	public const CIDADES = [
		'americana'            => 'Americana',
		'santa-barbara-doeste' => "Santa Bárbara d'Oeste",
		'nova-odessa'          => 'Nova Odessa',
		'sumare'               => 'Sumaré',
	];

	public const CATEGORIAS = [ 'Show', 'Teatro', 'Festa', 'Infantil', 'Gastronomia', 'Esporte', 'Cultura', 'Curso/Oficina', 'Feira' ];

	public static function registrar(): void {
		$objetos = [ 'agenda_evento', 'agenda_local' ];

		register_taxonomy(
			'agenda_cidade',
			$objetos,
			[
				'label'             => 'Cidades',
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => [ 'slug' => 'agenda/cidade' ],
			]
		);

		register_taxonomy(
			'agenda_categoria',
			$objetos,
			[
				'label'             => 'Categorias da Agenda',
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => [ 'slug' => 'agenda/categoria' ],
			]
		);
	}
}
