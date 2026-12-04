<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Courriel;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Courriel\ReglagesEnvoi;
use PHPMailer\PHPMailer\Exception as ExceptionPhpMailer;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Envoi par PHPMailer (ADR 0042) : SMTP avec STARTTLS ou TLS implicite et
 * certificat vérifié, ou fonction mail() de l'hébergement. Texte brut en UTF-8.
 */
final class TransportPhpMailer implements TransportInterface
{
    public const DELAI_SECONDES = 15;

    public function envoyer(Courriel $courriel, ReglagesEnvoi $reglages, ?string $motDePasse): ?string
    {
        $mail = new PHPMailer(true);
        try {
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
            $mail->XMailer = ' ';
            if ('smtp' === $reglages->mode) {
                $mail->isSMTP();
                $mail->Host = $reglages->hote;
                $mail->Port = $reglages->port;
                $mail->Timeout = self::DELAI_SECONDES;
                $mail->SMTPSecure = match ($reglages->securite) {
                    'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                    'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                    default => '',
                };
                // Sans chiffrement demandé, ne pas tenter STARTTLS de soi-même (Mailpit, relais local).
                $mail->SMTPAutoTLS = 'aucune' !== $reglages->securite;
                if ('' !== $reglages->identifiant) {
                    $mail->SMTPAuth = true;
                    $mail->Username = $reglages->identifiant;
                    $mail->Password = (string) $motDePasse;
                }
            } else {
                $mail->isMail();
            }
            $mail->setFrom($reglages->expediteur, $reglages->expediteurNom, false);
            $mail->addAddress($courriel->destinataire);
            $mail->Subject = $courriel->sujet;
            $mail->Body = $courriel->texte;
            $mail->isHTML(false);
            $mail->send();

            return null;
        } catch (ExceptionPhpMailer $e) {
            return self::nettoyer($e->getMessage(), $motDePasse);
        } catch (\Throwable $e) {
            return self::nettoyer('erreur : '.$e->getMessage(), $motDePasse);
        } finally {
            $mail->smtpClose();
        }
    }

    /** Message d'erreur court, sans le mot de passe s'il y figurait. */
    private static function nettoyer(string $message, ?string $motDePasse): string
    {
        if (null !== $motDePasse && '' !== $motDePasse) {
            $message = str_replace($motDePasse, '***', $message);
        }

        return mb_substr(trim(strip_tags($message)), 0, 255);
    }
}
