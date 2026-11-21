/**
 * Bloc « Catalogue portail-asso » : réglages dans la barre latérale, aperçu
 * rendu par le serveur (même code que le shortcode [pa_stock]). Sans étape de
 * construction : utilise les bibliothèques fournies par WordPress.
 */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'portail-asso/stock', {
		apiVersion: 2,
		title: __( 'Catalogue portail-asso', 'portail-asso-wp' ),
		description: __( 'Objets publiés par le portail de l’association (vélos à vendre, à prêter…).', 'portail-asso-wp' ),
		category: 'widgets',
		icon: 'grid-view',
		keywords: [ 'vélo', 'stock', 'portail' ],
		supports: { html: false },
		edit: function ( props ) {
			var a = props.attributes;
			var maj = function ( cle ) {
				return function ( valeur ) {
					var changement = {};
					changement[ cle ] = valeur;
					props.setAttributes( changement );
				};
			};

			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Objets affichés', 'portail-asso-wp' ) },
						el( components.TextControl, {
							label: __( 'Destination', 'portail-asso-wp' ),
							help: __( 'Code de la destination : vente, pret… Vide : toutes les destinations publiées.', 'portail-asso-wp' ),
							value: a.liste,
							onChange: maj( 'liste' ),
						} ),
						el( components.TextControl, {
							label: __( 'Famille', 'portail-asso-wp' ),
							help: __( 'Code de la famille (velo, accessoire…), facultatif.', 'portail-asso-wp' ),
							value: a.famille,
							onChange: maj( 'famille' ),
						} ),
						el( components.TextControl, {
							label: __( 'Catégorie', 'portail-asso-wp' ),
							help: __( 'Code de la catégorie, facultatif.', 'portail-asso-wp' ),
							value: a.categorie,
							onChange: maj( 'categorie' ),
						} ),
						el( components.RangeControl, {
							label: __( 'Colonnes', 'portail-asso-wp' ),
							value: a.colonnes,
							min: 1,
							max: 6,
							onChange: maj( 'colonnes' ),
						} ),
						el( components.RangeControl, {
							label: __( 'Objets par page', 'portail-asso-wp' ),
							value: a.parPage,
							min: 1,
							max: 100,
							onChange: maj( 'parPage' ),
						} ),
						el( components.ToggleControl, {
							label: __( 'Filtres pour les visiteurs', 'portail-asso-wp' ),
							help: __( 'Listes Catégorie et Taille au-dessus de la grille.', 'portail-asso-wp' ),
							checked: a.filtres,
							onChange: maj( 'filtres' ),
						} )
					)
				),
				el( ServerSideRender, { block: 'portail-asso/stock', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
