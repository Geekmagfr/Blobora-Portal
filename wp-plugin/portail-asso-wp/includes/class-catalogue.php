<?php
/**
 * Shortcode [pa_stock] et bloc « Catalogue portail-asso ».
 *
 * @package PortailAssoWp
 */

namespace PortailAssoWp;

defined( 'ABSPATH' ) || exit;

/**
 * Affiche la grille des objets publiés ; un clic ouvre la fiche sur la même page
 * (paramètre ?pa_objet=VELO-000123). Lecture seule : aucune écriture vers le portail.
 *
 * Attributs : liste (destination : vente, pret…), famille, categorie, taille,
 * colonnes (1 à 6, défaut 3), par_page (1 à 100, défaut 12), filtres (oui / non).
 */
final class Catalogue {

	const PARAMETRES = array( 'pa_objet', 'pa_page', 'pa_categorie', 'pa_taille' );

	/** @var int Numéro du catalogue sur la page. */
	private static $instance = 0;

	/** @var bool Une fiche a déjà été affichée sur cette page. */
	private static $fiche_affichee = false;

	/**
	 * Enregistre le shortcode, le bloc et la feuille de style.
	 */
	public static function enregistrer() {
		wp_register_style( 'portail-asso-wp', plugins_url( 'assets/css/portail-asso-wp.css', PORTAIL_ASSO_WP_FICHIER ), array(), PORTAIL_ASSO_WP_VERSION );
		add_shortcode( 'pa_stock', array( self::class, 'shortcode' ) );

		wp_register_script(
			'portail-asso-wp-bloc',
			plugins_url( 'assets/js/bloc.js', PORTAIL_ASSO_WP_FICHIER ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			PORTAIL_ASSO_WP_VERSION,
			true
		);
		wp_set_script_translations( 'portail-asso-wp-bloc', 'portail-asso-wp', plugin_dir_path( PORTAIL_ASSO_WP_FICHIER ) . 'languages' );
		register_block_type(
			'portail-asso/stock',
			array(
				'api_version'     => 2,
				'editor_script'   => 'portail-asso-wp-bloc',
				'style'           => 'portail-asso-wp',
				'render_callback' => array( self::class, 'bloc' ),
				'attributes'      => array(
					'liste'     => array( 'type' => 'string', 'default' => 'vente' ),
					'famille'   => array( 'type' => 'string', 'default' => '' ),
					'categorie' => array( 'type' => 'string', 'default' => '' ),
					'colonnes'  => array( 'type' => 'number', 'default' => 3 ),
					'parPage'   => array( 'type' => 'number', 'default' => 12 ),
					'filtres'   => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);
	}

	/**
	 * Oublie les catalogues déjà affichés (nouvelle page rendue dans le même processus).
	 */
	public static function reinitialiser() {
		self::$instance       = 0;
		self::$fiche_affichee = false;
	}

	/**
	 * Rendu du bloc : mêmes réglages que le shortcode.
	 *
	 * @param array<string, mixed> $attributs Attributs du bloc.
	 */
	public static function bloc( $attributs ) {
		$attributs = is_array( $attributs ) ? $attributs : array();

		return self::shortcode(
			array(
				'liste'     => $attributs['liste'] ?? '',
				'famille'   => $attributs['famille'] ?? '',
				'categorie' => $attributs['categorie'] ?? '',
				'colonnes'  => $attributs['colonnes'] ?? 3,
				'par_page'  => $attributs['parPage'] ?? 12,
				'filtres'   => ! empty( $attributs['filtres'] ) ? 'oui' : 'non',
			)
		);
	}

	/**
	 * Rendu du shortcode [pa_stock].
	 *
	 * @param array<string, mixed>|string $attributs Attributs du shortcode.
	 */
	public static function shortcode( $attributs ) {
		$a = shortcode_atts(
			array(
				'liste'     => '',
				'famille'   => '',
				'categorie' => '',
				'taille'    => '',
				'colonnes'  => 3,
				'par_page'  => 12,
				'filtres'   => 'non',
			),
			is_array( $attributs ) ? $attributs : array(),
			'pa_stock'
		);
		++self::$instance;
		wp_enqueue_style( 'portail-asso-wp' );

		$page_courante = remove_query_arg( self::PARAMETRES );
		$code          = self::parametre( 'pa_objet' );

		if ( Rendu::code_valable( $code ) ) {
			// Une seule fiche par page, affichée par le premier catalogue.
			if ( self::$fiche_affichee ) {
				return '';
			}
			self::$fiche_affichee = true;
			$reponse              = Client::get( '/objets/' . $code );
			$contenu              = is_wp_error( $reponse ) || ! is_array( $reponse['donnees'] )
				? ( is_wp_error( $reponse ) ? Rendu::erreur( $reponse ) : '' ) . '<p><a href="' . esc_url( $page_courante ) . '">← ' . esc_html__( 'Retour à la liste', 'portail-asso-wp' ) . '</a></p>'
				: Rendu::fiche( $reponse['donnees'], $page_courante, Reglages::tous()['texte_lien'] );

			return '<div class="pa-catalogue">' . $contenu . '</div>';
		}

		$filtres_visiteur = 'oui' === strtolower( (string) $a['filtres'] );
		$retenus          = array(
			'pa_categorie' => $filtres_visiteur ? self::parametre( 'pa_categorie' ) : '',
			'pa_taille'    => $filtres_visiteur ? self::parametre( 'pa_taille' ) : '',
		);
		$par_page = max( 1, min( 100, (int) $a['par_page'] ) );
		$page     = max( 1, (int) self::parametre( 'pa_page' ) );
		$reponse  = Client::get(
			'/objets',
			array(
				'destination' => sanitize_key( (string) $a['liste'] ),
				'famille'     => sanitize_key( (string) $a['famille'] ),
				'categorie'   => '' !== $retenus['pa_categorie'] ? $retenus['pa_categorie'] : sanitize_key( (string) $a['categorie'] ),
				'taille'      => '' !== $retenus['pa_taille'] ? $retenus['pa_taille'] : sanitize_text_field( (string) $a['taille'] ),
				'page'        => $page > 1 ? $page : null,
				'par_page'    => $par_page,
			)
		);
		if ( is_wp_error( $reponse ) ) {
			return '<div class="pa-catalogue">' . Rendu::erreur( $reponse ) . '</div>';
		}

		$html = '<div class="pa-catalogue">';
		if ( $filtres_visiteur ) {
			$choix = Client::get( '/categories' );
			if ( ! is_wp_error( $choix ) && is_array( $choix['donnees'] ) ) {
				$html .= Rendu::filtres( $choix['donnees'], $retenus, $page_courante, self::$instance );
			}
		}
		$objets = is_array( $reponse['donnees'] ) ? $reponse['donnees'] : array();
		$html  .= Rendu::grille(
			$objets,
			max( 1, min( 6, (int) $a['colonnes'] ) ),
			static function ( $code ) use ( $page_courante ) {
				return add_query_arg( 'pa_objet', $code, $page_courante );
			}
		);
		$pages = (int) ( $reponse['pagination']['pages'] ?? 1 );
		$html .= Rendu::pagination(
			min( $page, max( 1, $pages ) ),
			$pages,
			static function ( $numero ) use ( $page_courante, $retenus ) {
				return add_query_arg( array_filter( $retenus + array( 'pa_page' => $numero > 1 ? $numero : '' ) ), $page_courante );
			}
		);

		return $html . '</div>';
	}

	/**
	 * Paramètre de la page (?pa_…), nettoyé ; chaîne vide s'il est absent.
	 *
	 * @param string $nom Nom du paramètre.
	 */
	private static function parametre( $nom ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule, aucun effet.
		$valeur = isset( $_GET[ $nom ] ) && is_string( $_GET[ $nom ] ) ? sanitize_text_field( wp_unslash( $_GET[ $nom ] ) ) : '';

		return mb_substr( $valeur, 0, 100 );
	}
}
