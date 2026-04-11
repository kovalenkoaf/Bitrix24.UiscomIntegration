<?php

global $APPLICATION;

use Bitrix\Main\Localization\Loc as Loc;
use Bitrix\Main\Application;
use Bitrix\Main\Loader as Loader;
use Bitrix\Main\Config\Option as Option;

$module_id = 'bit.uiscom.integration';
Loader::includeModule($module_id);
Loader::includeModule('voximplant');

$request = Application::getInstance()->getContext()->getRequest();
$request = $request->getPostList();

foreach ($request as $keyRequest => $arParams)
{
    if ($keyRequest == 'main')
    {
        foreach ($arParams as $keyParams => $valueParams)
        {
            Option::set($module_id, $keyParams , $valueParams);
        }
    }

}
$options[] = Loc::getMessage('BUISI_TITLE__ENABLE');

$selectItemYesNo = [
    'Y' => Loc::getMessage('BUISI_FIELD_ANSWER__YES'),
    'N' => Loc::getMessage('BUISI_FIELD_ANSWER__NO'),
];

$itemEnable = [
    'main[enable]',
    Loc::getMessage('BUISI_FIELD_LABEL__ENABLE'),
    Option::get($module_id, 'enable' , 'N'),
    array("selectbox", $selectItemYesNo),
];
$options[] = $itemEnable;

$options[] = Loc::getMessage('BUISI_TITLE__PERSONAL');

$itemEnable = [
    'main[api_key]',
    Loc::getMessage('BUISI_FIELD_LABEL__SIGN_KEY'),
    Option::get($module_id, 'api_key' , ''),
    array("text"),
];
$options[] = $itemEnable;

$itemEnable = [
    'main[minutestoget]',
    Loc::getMessage('BUISI_FIELD_minutestoget'),
    Option::get($module_id, 'minutestoget' , ''),
    array("text"),
];
$options[] = $itemEnable;

$aTabs = array(
    array(
        "DIV"       => "main",
        "TAB"       => 'Настройки модуля',
        "TITLE"     => 'Настройки модуля',
        "OPTIONS"   => $options,
    ),
);

$tabControl = new CAdminTabControl(
    "tabControl",
    $aTabs
);

$tabControl->Begin(); ?>
    <style type="text/css">
        option[selected]{
            background: #e0e8ea;
        }
    </style>
    <form class="rules_form" action="<? echo($APPLICATION->GetCurPage()); ?>?mid=<? echo($module_id); ?>&lang=<? echo(LANG); ?>" method="post">
        <? foreach($aTabs as $aTab) :
            if($aTab["OPTIONS"])
            {
                $tabControl->BeginNextTab();
                __AdmSettingsDrawList($module_id, $aTab["OPTIONS"]);
            }
                    endforeach;
        $tabControl->Buttons();
        ?>
        <input type="submit" value="Сохранить" class="adm-btn-save" />
        <? echo(bitrix_sessid_post()); ?>
    </form>
<?php $tabControl->End(); ?>