<?php
defined('B_PROLOG_INCLUDED') || die;

Bitrix\Main\Loader::registerAutoloadClasses(
    "it.uiscom.integration",
    array(
        "It\UiscomIntegration\Main" => "lib/main.php",
    )
);