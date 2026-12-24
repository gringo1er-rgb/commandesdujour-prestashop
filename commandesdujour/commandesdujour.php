<?php
/**
 * Cockpit mobile : commandes et clients du jour pour PrestaShop 9.
 * Expose une API REST protégée par token, consommée par l'app Android « Commandes du jour ».
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class CommandesDuJour extends Module
{
    const CONFIG_ENABLED = 'COMMANDESDUJOUR_ENABLED';
    const CONFIG_TOKEN_HASH = 'COMMANDESDUJOUR_TOKEN_HASH';
    const CONFIG_TOKEN_HINT = 'COMMANDESDUJOUR_TOKEN_HINT';

    public function __construct()
    {
        $this->name = 'commandesdujour';
        $this->tab = 'administration';
        $this->version = '1.4.0';
        $this->author = 'Hervé D';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Commandes du jour';
        $this->description = 'Cockpit mobile : administrez les commandes et clients du jour depuis une application Android.';
        $this->confirmUninstall = 'Désinstaller ce module ? Le token API sera révoqué et l\'application mobile ne pourra plus se connecter.';
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        Configuration::updateValue(self::CONFIG_ENABLED, 1);

        $tab = new Tab();
        $tab->class_name = 'AdminCommandesDuJour';
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('SELL');
        $tab->position = 10;
        foreach (Language::getIDs(false) as $idLang) {
            $tab->name[$idLang] = 'Commandes du jour';
        }
        if (!$tab->add()) {
            return false;
        }

        return true;
    }

    public function uninstall()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminCommandesDuJour');
        if ($idTab) {
            $tab = new Tab($idTab);
            $tab->delete();
        }
        Configuration::deleteByName([
            self::CONFIG_ENABLED,
            self::CONFIG_TOKEN_HASH,
            self::CONFIG_TOKEN_HINT,
        ]);

        return parent::uninstall();
    }

    /**
     * Génère un nouveau token API. Le plain n'est affiché qu'une fois ;
     * seul son hash est stocké.
     */
    public static function generateToken()
    {
        $token = 'cdj-' . bin2hex(random_bytes(20));
        Configuration::updateValue(self::CONFIG_TOKEN_HASH, hash('sha256', $token));
        Configuration::updateValue(self::CONFIG_TOKEN_HINT, substr($token, 0, 8) . '…' . substr($token, -4));

        return $token;
    }

    public static function hasToken()
    {
        return (bool) Configuration::get(self::CONFIG_TOKEN_HASH);
    }

    public static function tokenHint()
    {
        return (string) Configuration::get(self::CONFIG_TOKEN_HINT);
    }

    public static function checkToken($candidate)
    {
        $hash = (string) Configuration::get(self::CONFIG_TOKEN_HASH);
        if ($hash === '' || !is_string($candidate) || $candidate === '') {
            return false;
        }

        return hash_equals($hash, hash('sha256', $candidate));
    }

    public static function apiEnabled()
    {
        return (bool) Configuration::get(self::CONFIG_ENABLED);
    }

    /** URL de base de l'API, affichée dans la page de configuration BO. */
    public function getApiBaseUrl()
    {
        return $this->context->link->getBaseLink(null, null, true)
            . 'index.php?fc=module&module=' . $this->name . '&controller=api';
    }
}
