<?php
/**
 * Page de configuration BO : activation de l'API + gestion du token.
 * PS9 : pas de l() dans les contrôleurs, chaînes littérales FR ;
 * le contenu HTML est assigné AVANT parent::initContent().
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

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
        $apiUrl = $this->module->getApiBaseUrl();

        $html = '<div class="card mb-3">'
            . '<h2 class="card-header">Fonctionnement</h2><div class="card-block">'
            . '<p>Ce module expose une API JSON que consomme l\'application Android <strong>Commandes du jour</strong> '
            . '(commandes et clients du jour, détail de commande, changement de statut, recherche).</p>'
            . '<p><strong>URL de la boutique à saisir dans l\'application :</strong></p>'
            . '<p><code style="word-break:break-all">' . htmlspecialchars($this->context->shop->getBaseURL(), ENT_QUOTES, 'UTF-8') . '</code></p>'
            . '<p>Le token s\'envoie dans l\'en-tête <code>X-Api-Token</code>. Utilisez de préférence une boutique en HTTPS.</p>'
            . '</div></div>';

        $html .= '<div class="card mb-3">'
            . '<h2 class="card-header">État</h2><div class="card-block">'
            . '<p>API : ' . ($enabled ? '<span class="badge badge-success">Activée</span>' : '<span class="badge badge-danger">Désactivée</span>') . '</p>'
            . '<p>Token : ' . ($hasToken
                ? '<span class="badge badge-success">Défini</span> <code>' . htmlspecialchars(CommandesDuJour::tokenHint(), ENT_QUOTES, 'UTF-8') . '</code>'
                : '<span class="badge badge-warning">Aucun</span> — générez un token pour connecter l\'application.') . '</p>'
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
            . 'onclick="return confirm(\'Générer un nouveau token ? L\'ancien sera immédiatement révoqué et l\'application devra être reconfigurée.\');">Générer un nouveau token</button>'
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
            $this->confirmations[] = 'Nouveau token API (affiché une seule fois, copiez-le maintenant) : ' . $this->newToken;
        }

        if (Tools::isSubmit('cdj_save')) {
            Configuration::updateValue(CommandesDuJour::CONFIG_ENABLED, (int) Tools::isSubmit('cdj_enabled'));
            $this->confirmations[] = 'Paramètres enregistrés.';
        }

        parent::postProcess();
    }
}
