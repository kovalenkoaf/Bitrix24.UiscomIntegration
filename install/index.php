<?php
IncludeModuleLangFile(__FILE__);

use \Bitrix\Main\ModuleManager;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Config\Option as Option;
use \Bitrix\Main\Application;

Loc::loadMessages(__FILE__);

class bit_uiscom_integration extends CModule
{
    public $MODULE_ID;
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;

    const PATH_TO_FILES = 'files';

    function __construct()
    {
        if (file_exists(__DIR__."/version.php")) {
            $arModuleVersion = [];

            include_once(__DIR__."/version.php");

            $this->MODULE_ID = "bit.uiscom.integration";
            $this->MODULE_VERSION = $arModuleVersion["VERSION"];
            $this->MODULE_VERSION_DATE = $arModuleVersion["VERSION_DATE"];
            $this->MODULE_NAME = Loc::getMessage("MODULE_NAME_BUISI");
            $this->MODULE_DESCRIPTION = Loc::getMessage("MODULE_DESCRIPTION_BUISI");
            $this->PARTNER_NAME = Loc::getMessage('MODULE_PARTNER_NAME_BUISI');
            $this->PARTNER_URI = Loc::getMessage('MODULE_PARTNER_URI_BUISI');
        }
    }

    public function DoInstall()
    {
        global $APPLICATION;
        ModuleManager::registerModule($this->MODULE_ID);
         }

    function DoUninstall()
    {
        global $APPLICATION;
        ModuleManager::unRegisterModule($this->MODULE_ID);
    }

}