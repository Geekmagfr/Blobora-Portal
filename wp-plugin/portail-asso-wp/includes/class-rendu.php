<?php
/**
 * Mise en forme HTML du catalogue. Toute donnée reçue du portail est échappée
 * (esc_html, esc_attr, esc_url) et toute adresse doit pointer vers le portail.
 *
 * @package PortailAssoWp
 */

namespace PortailAssoWp;

defined( 'ABSPATH' ) || exit;

/**
 * Grille, fiche, filtres, pagination et messages.
 */
final class Rendu {

	/** Champs fixes montrés sur la fiche, dans l'ordre (s'ils sont publics sur le portail). */
	const CHAMPS = array( 'marque', 'modele', 'couleur', 'taille', 'etat' );

	/**
	 * Grille de cartes.
	 *
	 * @param array<int, array<string, mixed>> $objets Objets de l'API.
	 * @param int                              $colonnes Nombre de colonnes sur grand écran.
	 * @param callable                         $lien_fiche Adresse de la fiche d'un code.
	 */
	public static function grille( array $objets, $colonnes, callable $lien_fiche ) {
		if ( array() === $objets ) {
			return '<p class="pa-catalogue__vide">' . esc_html__( 'Aucun objet disponible pour le moment.', 'portail-asso-wp' ) . '</p>';
		}
		$html = '<ul class="pa-catalogue__grille" style="--pa-colonnes:' . (int) $colonnes . '">';
		foreach ( $objets as $objet ) {
			if ( ! is_array( $objet ) || ! self::code_valable( $objet['code'] ?? null ) ) {
				continue;
			}
			$titre     = self::titre( $objet );
			$miniature = self::url_portail( $objet['photos'][0]['miniature'] ?? '' );
			$html     .= '<li class="pa-carte"><a class="pa-carte__lien" href="' . esc_url( $lien_fiche( $objet['code'] ) ) . '">';
			$html     .= '' !== $miniature
				? '<img class="pa-carte__photo" src="' . esc_url( $miniature ) . '" alt="" loading="lazy" width="320" height="240">'
				: '<span class="pa-carte__photo pa-carte__photo--absente" aria-hidden="true"></span>';
			$html     .= '<span class="pa-carte__titre">' . esc_html( $titre ) . '</span></a>';
			$html     .= '<span class="pa-carte__details">' . self::details( $objet ) . '</span></li>';
		}

		return $html . '</ul>';
	}

	/**
	 * Fiche d'un objet.
	 *
	 * @param array<string, mixed> $objet Objet de l'API.
	 * @param string               $retour Adresse de la grille.
	 * @param string               $texte_lien Texte du lien vers le portail.
	 */
	public static function fiche( array $objet, $retour, $texte_lien ) {
		$titre = self::titre( $objet );
		$html  = '<article class="pa-fiche">';
		$html .= '<p><a class="pa-fiche__retour" href="' . esc_url( $retour ) . '">← ' . esc_html__( 'Retour à la liste', 'portail-asso-wp' ) . '</a></p>';
		$html .= '<h2 class="pa-fiche__titre">' . esc_html( $titre ) . '</h2>';
		$html .= '<p class="pa-carte__details">' . self::details( $objet ) . '</p>';

		$photos = is_array( $objet['photos'] ?? null ) ? $objet['photos'] : array();
		if ( array() !== $photos ) {
			$html .= '<ul class="pa-fiche__photos">';
			foreach ( array_values( $photos ) as $i => $photo ) {
				$grande    = self::url_portail( $photo['url'] ?? '' );
				$miniature = self::url_portail( $photo['miniature'] ?? '' );
				if ( '' === $grande || '' === $miniature ) {
					continue;
				}
				/* translators: 1 : numéro de la photo, 2 : nom de l'objet. */
				$alt   = sprintf( __( 'Photo %1$d : %2$s', 'portail-asso-wp' ), $i + 1, $titre );
				$html .= '<li><a href="' . esc_url( $grande ) . '"><img src="' . esc_url( $miniature ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy"></a></li>';
			}
			$html .= '</ul>';
		}

		$lignes = '';
		$libelles = array(
			'marque'  => __( 'Marque', 'portail-asso-wp' ),
			'modele'  => __( 'Modèle', 'portail-asso-wp' ),
			'couleur' => __( 'Couleur', 'portail-asso-wp' ),
			'taille'  => __( 'Taille', 'portail-asso-wp' ),
			'etat'    => __( 'État', 'portail-asso-wp' ),
		);
		foreach ( self::CHAMPS as $champ ) {
			if ( isset( $objet[ $champ ] ) && is_scalar( $objet[ $champ ] ) && '' !== (string) $objet[ $champ ] ) {
				$lignes .= '<dt>' . esc_html( $libelles[ $champ ] ) . '</dt><dd>' . esc_html( (string) $objet[ $champ ] ) . '</dd>';
			}
		}
		foreach ( is_array( $objet['caracteristiques'] ?? null ) ? $objet['caracteristiques'] : array() as $c ) {
			if ( isset( $c['libelle'], $c['valeur'] ) && is_scalar( $c['libelle'] ) && is_scalar( $c['valeur'] ) ) {
				$lignes .= '<dt>' . esc_html( (string) $c['libelle'] ) . '</dt><dd>' . esc_html( (string) $c['valeur'] ) . '</dd>';
			}
		}
		if ( '' !== $lignes ) {
			$html .= '<dl class="pa-fiche__caracteristiques">' . $lignes . '</dl>';
		}
		$portail = self::url_portail( $objet['url'] ?? '' );
		if ( '' !== $portail ) {
			$html .= '<p><a class="pa-fiche__portail" href="' . esc_url( $portail ) . '">' . esc_html( $texte_lien ) . '</a></p>';
		}

		return $html . '</article>';
	}

	/**
	 * Filtres Catégorie et Taille (formulaire GET vers la page courante).
	 *
	 * @param array<string, mixed> $choix Réponse de /categories (clé « donnees »).
	 * @param array<string, string> $retenus Filtres en cours (pa_categorie, pa_taille).
	 * @param string               $action Page courante sans paramètres du catalogue.
	 * @param int                  $instance Numéro du catalogue sur la page (identifiants uniques).
	 */
	public static function filtres( array $choix, array $retenus, $action, $instance ) {
		$id   = 'pa-' . (int) $instance;
		$html = '<form class="pa-catalogue__filtres" method="get" action="' . esc_url( strtok( $action, '?' ) ) . '">';
		// Les paramètres de la page (?page_id=…, ?lang=…) sont repris tels quels.
		$requete = wp_parse_url( $action, PHP_URL_QUERY );
		if ( is_string( $requete ) ) {
			wp_parse_str( $requete, $parametres );
			foreach ( $parametres as $nom => $valeur ) {
				if ( is_scalar( $valeur ) ) {
					$html .= '<input type="hidden" name="' . esc_attr( (string) $nom ) . '" value="' . esc_attr( (string) $valeur ) . '">';
				}
			}
		}

		$categories = is_array( $choix['categories'] ?? null ) ? $choix['categories'] : array();
		$html      .= '<p><label for="' . esc_attr( $id ) . '-categorie">' . esc_html__( 'Catégorie', 'portail-asso-wp' ) . '</label> ';
		$html      .= '<select id="' . esc_attr( $id ) . '-categorie" name="pa_categorie"><option value="">' . esc_html__( 'Toutes', 'portail-asso-wp' ) . '</option>';
		foreach ( $categories as $c ) {
			if ( ! isset( $c['categorie_code'], $c['categorie'] ) ) {
				continue;
			}
			$html .= '<option value="' . esc_attr( (string) $c['categorie_code'] ) . '"' . selected( $retenus['pa_categorie'], (string) $c['categorie_code'], false ) . '>'
				. esc_html( (string) $c['categorie'] ) . '</option>';
		}
		$html .= '</select></p>';

		$tailles = is_array( $choix['tailles'] ?? null ) ? $choix['tailles'] : array();
		if ( array() !== $tailles ) {
			$html .= '<p><label for="' . esc_attr( $id ) . '-taille">' . esc_html__( 'Taille', 'portail-asso-wp' ) . '</label> ';
			$html .= '<select id="' . esc_attr( $id ) . '-taille" name="pa_taille"><option value="">' . esc_html__( 'Toutes', 'portail-asso-wp' ) . '</option>';
			foreach ( $tailles as $taille ) {
				if ( is_scalar( $taille ) ) {
					$html .= '<option value="' . esc_attr( (string) $taille ) . '"' . selected( $retenus['pa_taille'], (string) $taille, false ) . '>' . esc_html( (string) $taille ) . '</option>';
				}
			}
			$html .= '</select></p>';
		}

		return $html . '<p><button type="submit">' . esc_html__( 'Filtrer', 'portail-asso-wp' ) . '</button></p></form>';
	}

	/**
	 * Liens Précédent / Suivant.
	 *
	 * @param int      $page Page courante.
	 * @param int      $pages Nombre de pages.
	 * @param callable $lien_page Adresse d'une page.
	 */
	public static function pagination( $page, $pages, callable $lien_page ) {
		if ( $pages <= 1 ) {
			return '';
		}
		$html = '<nav class="pa-catalogue__pagination" aria-label="' . esc_attr__( 'Pages du catalogue', 'portail-asso-wp' ) . '">';
		if ( $page > 1 ) {
			$html .= '<a href="' . esc_url( $lien_page( $page - 1 ) ) . '">← ' . esc_html__( 'Précédent', 'portail-asso-wp' ) . '</a> ';
		}
		/* translators: 1 : page courante, 2 : nombre de pages. */
		$html .= '<span>' . esc_html( sprintf( __( 'Page %1$d sur %2$d', 'portail-asso-wp' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			$html .= ' <a href="' . esc_url( $lien_page( $page + 1 ) ) . '">' . esc_html__( 'Suivant', 'portail-asso-wp' ) . ' →</a>';
		}

		return $html . '</nav>';
	}

	/**
	 * Message pour le visiteur ; le détail technique n'est montré qu'aux administrateurs.
	 *
	 * @param \WP_Error $erreur Erreur du client.
	 */
	public static function erreur( \WP_Error $erreur ) {
		$message = 'pa_introuvable' === $erreur->get_error_code()
			? $erreur->get_error_message()
			: __( 'Le catalogue est momentanément indisponible.', 'portail-asso-wp' );
		$html = '<p class="pa-catalogue__erreur">' . esc_html( $message ) . '</p>';
		if ( current_user_can( 'manage_options' ) && 'pa_introuvable' !== $erreur->get_error_code() ) {
			$html .= '<p class="pa-catalogue__erreur"><small>' . esc_html( $erreur->get_error_message() ) . '</small></p>';
		}

		return $html;
	}

	/**
	 * Code d'objet du portail (VELO-000123).
	 *
	 * @param mixed $code Valeur à vérifier.
	 */
	public static function code_valable( $code ) {
		return is_string( $code ) && 1 === preg_match( '/^[A-Z][A-Z0-9]{1,9}-\d{6}$/', $code );
	}

	/**
	 * Adresse reçue du portail, gardée seulement si elle pointe vers le portail réglé.
	 *
	 * @param mixed $url Adresse reçue.
	 */
	public static function url_portail( $url ) {
		$base = Reglages::url();
		if ( ! is_string( $url ) || '' === $base ) {
			return '';
		}
		$hote_attendu = wp_parse_url( $base, PHP_URL_HOST );
		$hote         = wp_parse_url( $url, PHP_URL_HOST );
		$schema       = wp_parse_url( $url, PHP_URL_SCHEME );

		return is_string( $hote ) && strtolower( $hote ) === strtolower( (string) $hote_attendu ) && in_array( $schema, array( 'http', 'https' ), true ) ? $url : '';
	}

	/**
	 * Titre d'un objet : désignation publique, sinon catégorie et code.
	 *
	 * @param array<string, mixed> $objet Objet de l'API.
	 */
	private static function titre( array $objet ) {
		if ( isset( $objet['designation'] ) && is_string( $objet['designation'] ) && '' !== $objet['designation'] ) {
			return $objet['designation'];
		}

		return trim( (string) ( $objet['categorie']['libelle'] ?? '' ) . ' ' . (string) ( $objet['code'] ?? '' ) );
	}

	/**
	 * Destination, catégorie, taille et prix.
	 *
	 * @param array<string, mixed> $objet Objet de l'API.
	 */
	private static function details( array $objet ) {
		$html = '';
		if ( isset( $objet['destination']['libelle'] ) && is_scalar( $objet['destination']['libelle'] ) ) {
			$html .= '<span class="pa-pastille">' . esc_html( (string) $objet['destination']['libelle'] ) . '</span> ';
		}
		if ( isset( $objet['categorie']['libelle'] ) && is_scalar( $objet['categorie']['libelle'] ) ) {
			$html .= '<span>' . esc_html( (string) $objet['categorie']['libelle'] ) . '</span> ';
		}
		if ( isset( $objet['taille'] ) && is_scalar( $objet['taille'] ) && '' !== (string) $objet['taille'] ) {
			/* translators: %s : taille. */
			$html .= '<span>' . esc_html( sprintf( __( 'Taille %s', 'portail-asso-wp' ), (string) $objet['taille'] ) ) . '</span> ';
		}
		if ( isset( $objet['prix_vente_envisage'] ) && is_numeric( $objet['prix_vente_envisage'] ) ) {
			$html .= '<strong class="pa-prix">' . esc_html( number_format_i18n( (float) $objet['prix_vente_envisage'], 2 ) . ' €' ) . '</strong>';
		}

		return trim( $html );
	}
}
