<?php
/**
 * Page de configuration BO : activation de l'API + gestion du token + QR code de connexion rapide.
 * PS9 : pas de l() dans les contrôleurs, chaînes littérales FR ;
 * le contenu HTML est assigné AVANT parent::initContent().
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../classes/QrCodeSvg.php';

class AdminCommandesDuJourController extends AdminController
{
    /** @var string|null Token en clair, affiché une seule fois après génération. */
    private $newToken;

    public function __construct()
    {
        $this->module = Module::getInstanceByName('commandesdujour');
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Commandes du jour';
    }

    public function initContent()
    {
        $this->pageTitle = 'Commandes du jour — Cockpit mobile';

        $enabled = CommandesDuJour::apiEnabled();
        $hasToken = CommandesDuJour::hasToken();
        $shopUrl = rtrim((string) $this->context->shop->getBaseURL(true), '/');

        $html = '';

        // Carte QR code affichée immédiatement après génération d'un nouveau token
        if (!empty($this->newToken)) {
            $payload = 'cdj://connect?url=' . rawurlencode($shopUrl) . '&token=' . rawurlencode($this->newToken);
            $qrSvg = '';
            try {
                $qrSvg = CommandesDuJourQrCodeSvg::renderSvg($payload, 230);
            } catch (Exception $e) {
                $qrSvg = '<p class="text-danger">Impossible de générer le QR code : '
                    . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
            }

            $safeUrl = htmlspecialchars($shopUrl, ENT_QUOTES, 'UTF-8');
            $safeToken = htmlspecialchars($this->newToken, ENT_QUOTES, 'UTF-8');

            $html .= '<div class="card mb-3" style="border:2px solid #00a4b8;">'
                . '<h2 class="card-header" style="background:#011b3a;color:#ffffff;">Connexion rapide par QR code</h2>'
                . '<div class="card-block" style="display:flex;flex-wrap:wrap;gap:24px;align-items:center;">'
                . '<div style="padding:12px;background:#ffffff;border:1px solid #dbe4ee;border-radius:14px;display:inline-block;">'
                . $qrSvg
                . '</div>'
                . '<div style="flex:1;min-width:260px;">'
                . '<p style="font-size:15px;"><strong>Scannez ce QR code depuis l\'application Android « Commandes du jour »</strong> '
                . '(bouton <em>Scanner un QR code</em> dans l\'écran de connexion / paramètres) pour remplir automatiquement l\'adresse et le token.</p>'
                . '<p class="mb-1"><strong>Boutique :</strong> <code style="word-break:break-all">' . $safeUrl . '</code></p>'
                . '<p class="mb-2"><strong>Token :</strong> <code id="cdj-plain-token" style="word-break:break-all">' . $safeToken . '</code> '
                . '<button type="button" class="btn btn-sm btn-outline-primary ml-2" onclick="'
                . 'navigator.clipboard && navigator.clipboard.writeText(document.getElementById(\'cdj-plain-token\').textContent);'
                . 'this.textContent=\'Copié ✓\';">Copier le token</button></p>'
                . '<p class="text-muted mb-0" style="font-size:13px;">'
                . 'Pour des raisons de sécurité, ce QR code est généré localement (aucun envoi externe) et n\'est affiché qu\'une seule fois : '
                . 'seul l\'empreinte SHA-256 du token est conservée en base.</p>'
                . '</div></div></div>';
        }

        $html .= '<div class="card mb-3">'
            . '<h2 class="card-header">Fonctionnement</h2><div class="card-block">'
            . '<p>Ce module expose une API JSON que consomme l\'application Android <strong>Commandes du jour</strong> '
            . '(commandes et clients du jour, détail de commande, changement de statut, recherche, widget Android).</p>'
            . '<p><strong>URL de la boutique à saisir dans l\'application :</strong></p>'
            . '<p><code style="word-break:break-all">' . htmlspecialchars($shopUrl, ENT_QUOTES, 'UTF-8') . '</code></p>'
            . '<p>Le token s\'envoie dans l\'en-tête <code>X-Api-Token</code>. Utilisez de préférence une boutique en HTTPS.</p>'
            . '</div></div>';

        $html .= '<div class="card mb-3">'
            . '<h2 class="card-header">État</h2><div class="card-block">'
            . '<p>API : ' . ($enabled ? '<span class="badge badge-success">Activée</span>' : '<span class="badge badge-danger">Désactivée</span>') . '</p>'
            . '<p>Token : ' . ($hasToken
                ? '<span class="badge badge-success">Défini</span> <code>' . htmlspecialchars(CommandesDuJour::tokenHint(), ENT_QUOTES, 'UTF-8') . '</code>'
                    . (empty($this->newToken) ? ' — cliquez sur <em>Générer un nouveau token</em> ci-dessous pour afficher un nouveau QR code.' : '')
                : '<span class="badge badge-warning">Aucun</span> — générez un token pour obtenir votre QR code et connecter l\'application.') . '</p>'
            . '</div></div>';

        $html .= '<div class="card">'
            . '<h2 class="card-header">Configuration</h2><div class="card-block">'
            . '<form method="post" action="">'
            . '<input type="hidden" name="tab" value="' . htmlspecialchars(Tools::getValue('tab', 'AdminCommandesDuJour'), ENT_QUOTES, 'UTF-8') . '">'
            . '<input type="hidden" name="controller" value="AdminCommandesDuJour">'
            . '<input type="hidden" name="token" value="' . htmlspecialchars((string) $this->token, ENT_QUOTES, 'UTF-8') . '">'
            . '<div class="form-group">'
            . '<div class="checkbox"><label><input type="checkbox" name="cdj_enabled" value="1"' . ($enabled ? ' checked' : '') . '> Activer l\'API mobile</label></div>'
            . '</div>'
            . '<div class="text-right">'
            . '<button type="submit" name="cdj_save" class="btn btn-primary">Enregistrer</button> '
            . '<button type="submit" name="cdj_generate" class="btn btn-default" '
            . 'onclick="return confirm(\'Générer un nouveau token et afficher son QR code ? L\\\'ancien token sera immédiatement révoqué et l\\\'application devra être reconfigurée.\');">Générer un nouveau token (QR code)</button>'
            . '</div>'
            . '</form></div></div>';

        $this->content = $html;

        parent::initContent();
    }

    public function postProcess()
    {
        if (Tools::isSubmit('cdj_save') || Tools::isSubmit('cdj_generate')) {
            if (!$this->checkToken()) {
                $this->errors[] = 'Jeton de sécurité invalide, rechargez la page.';
                parent::postProcess();

                return;
            }
        }

        if (Tools::isSubmit('cdj_generate')) {
            $this->newToken = CommandesDuJour::generateToken();
            $this->confirmations[] = 'Nouveau token API généré : scannez le QR code ci-dessous depuis l\'application Android (affiché une seule fois).';
        }

        if (Tools::isSubmit('cdj_save')) {
            Configuration::updateValue(CommandesDuJour::CONFIG_ENABLED, (int) Tools::isSubmit('cdj_enabled'));
            $this->confirmations[] = 'Paramètres enregistrés.';
        }

        parent::postProcess();
    }
}
