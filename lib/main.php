<?php

namespace Bit\UiscomIntegration;

use Bitrix\Main\Config\Option as Option;
use Bitrix\Main\Localization\Loc as Loc;
use Bitrix\Main\Loader as Loader;
use Bitrix\Main\Entity;

class Main
{
    const MODULE_ID = "it.uiscom.integration";
    const API_VERSION = "2.0";
    const API_TOKEN = "";
    const API_DOMEN = "dataapi.uiscom.ru";
    const API_URL = "Https://" . self::API_DOMEN . "/v" . self::API_VERSION;
    const CALL_STATUS__SUCCESS = 1;
    const CALL_STATUS__FAILED = 2;
    const CALL_TYPE_NAME__INCOMING = 'incoming';
    const CALL_TYPE_NAME__OUTBOUND = 'outbound';
    const CALL_TYPE_CODE__INCOMING = 2;
    const CALL_TYPE_CODE__OUTBOUND = 1;
    const CALL_STATUS_CODE__SUCCESS = 200;
    const CALL_STATUS_CODE__CANCELED = '603-S';
    const UNDEFINED_CLIENT_TAG_ID = 3702;

    static $blackList = null;

    public static function setupPhoneBlackList()
    {
        Loader::includeModule('crm');

        $resBlackList = \Bitrix\Voximplant\BlacklistTable::getList([]);
        $phoneNumber = [];
        while ($arBlackList = $resBlackList->Fetch()) {
            $phone = $arBlackList['NUMBER_E164'];
            $phone = preg_replace('/[^0-9,.]/', '', $phone);
            if (strlen($phone) > 10) {
                $phone = substr($phone, (strlen($phone) - 10));
            }
            if (!in_array($phone, $phoneNumber)) {
                $phoneNumber[] = \Bitrix\Main\UserPhoneAuthTable::normalizePhoneNumber($phone);
            }
        }

        $resExclusions = \Bitrix\Crm\Exclusion\Entity\ExclusionTable::getList([
            'filter' => [
                'TYPE_ID' => 1, // phone
            ],
        ]);
        while ($arExclusion = $resExclusions->Fetch()) {
            $phone = $arExclusion['CODE'];
            $phone = preg_replace('/[^0-9,.]/', '', $phone);
            if (strlen($phone) == 4) {
                continue;
            }
            if (strlen($phone) > 10) {
                $phone = substr($phone, (strlen($phone) - 10));
            }
            if (!in_array($phone, $phoneNumber)) {
                $phoneNumber[] = \Bitrix\Main\UserPhoneAuthTable::normalizePhoneNumber($phone);
            }
        }

        self::$blackList = $phoneNumber;
    }

    private static function checkNumberInBlackList($phone)
    {
        $phone = \Bitrix\Main\UserPhoneAuthTable::normalizePhoneNumber($phone);
        if (self::$blackList === null) {
            self::setupPhoneBlackList();
        }

        if (in_array($phone, self::$blackList)) {
            return true;
        }

        return false;
    }

    public static function isEnabled()
    {
        $enabled = Option::get(self::MODULE_ID, 'enable', 'N');
        if ($enabled == 'Y') {
            return true;
        }
        return false;
    }

    private static function getSignKey(): string
    {
        $token = Option::get(self::MODULE_ID, 'api_key', '');
        if (!empty($token)) {
            return $token;
        }
        return self::API_TOKEN;
    }

    private static function getMinutesGet(): string
    {
        $minutes = Option::get(self::MODULE_ID, 'minutestoget', '');
        if (intval($minutes) > 0) {
            return intval($minutes);
        }
        return 2;
    }

    public static function getCallsData()
    {
        $dateFrom = date('Y-m-d H:i:s', time() - self::getMinutesGet() * 60);
        $dateTo = date('Y-m-d H:i:s');
        $data = array(
            "jsonrpc" => "2.0",
            "id" => "1",
            "method" => "get.calls_report",
            "params" => array(
                "access_token" => self::getSignKey(),
                "date_from" => $dateFrom,
                "date_till" => $dateTo,
            )
        );

        $curl = curl_init(self::API_URL);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array('Content-Type:application/json'));
        curl_setopt($curl, CURLOPT_POST, 1);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($curl, CURLOPT_HEADER, false);
        $res = curl_exec($curl);
        curl_close($curl);
        $result = json_decode($res, JSON_UNESCAPED_UNICODE)["result"]["data"];

        return $result;
    }

    public static function importCalls()
    {
        if (self::isEnabled()) {
            $callsStatData = self::getCallsData();
            foreach ($callsStatData as $callStatData) {
                self::importCall($callStatData);
            }
        }
    }

    public static function importCall($callData)
    {
        Loader::includeModule('voximplant');
        $type = $callData['direction'] == "out" ? self::CALL_TYPE_NAME__OUTBOUND : self::CALL_TYPE_NAME__INCOMING;
        $clientPhone = $callData['contact_phone_number'];

        if (self::checkNumberInBlackList($clientPhone)) {
            return;
        }

        $staffPhone = $callData['virtual_phone_number'];

        //Временно пока не найдем механизма привязки пользователя ставим в качестве пользователя "Уникального пользователя"
        $portalUserId = \SB\Defines::DMITRIY_TZAREV_USER_ID;

        // если нет контакта или компании с указанным номером телефона, то создаем нового для привязки звонка
        $contact = \SB\Contacts::findByCommunication('PHONE', $clientPhone);
        $company = \SB\Company::findByCommunication('PHONE', $clientPhone);

        if (empty($contact) && empty($company)) {
            $CCrmContact = new \CCrmContact(false);
            $manager = \CUser::GetByID($portalUserId)->Fetch();
            $arFields_Contact_create = [
                'NAME' => 'Неизвестный номер телефона - ' . $clientPhone . ' - ' . $manager['LAST_NAME'],
                'ASSIGNED_BY_ID' => $portalUserId,
                'FM' => [
                    'PHONE' => array(
                        'n0' => array('VALUE' => $clientPhone, 'VALUE_TYPE' => 'WORK'),
                    )
                ],
                'UF_TAG' => [self::UNDEFINED_CLIENT_TAG_ID],
            ];
            $CCrmContactId = $CCrmContact->Add($arFields_Contact_create);
            $CrmEntityId = "C_" . $CCrmContactId;
        } else {
            if (!empty($contact)) {
                $CrmEntityId = "C_" . $contact[0]["ID"];
            } else {
                $CrmEntityId = "CO_" . $company[0]["ID"];
            }
        }

        $recordIds = false;
        if (is_array($callData['call_records']) && !empty($callData['call_records'])) {
            $recordIds = $callData['call_records'];
        }

        $callStatus = self::CALL_STATUS__SUCCESS;
        $callFailedCode = self::CALL_STATUS_CODE__SUCCESS;

        // Сначала проверяем нет ли в нашей статистике уже этой записи и если есть, то пропускаем ее
        $existingRecordRowInStatistic = \SB\HLBlock\UiscomCallRecord::getList([
            'filter' => [
                'UF_CALL_ID' => $callData["id"],
            ],
        ]);
        if (is_array($existingRecordRowInStatistic) && $existingRecordRowInStatistic) {
            $existingRecordRowInStatistic = reset($existingRecordRowInStatistic);
            if ($recordIds && !$existingRecordRowInStatistic['UF_RECORD_IDS']) {
                $data = ['UF_RECORD_IDS' => $recordIds];
                \SB\HLBlock\UiscomCallRecord::update(reset($existingRecordRowInStatistic)['ID'], $data);
            }
            return;
        }

        if ($callData['talk_duration'] <= 0) {
            $callStatus = self::CALL_STATUS__FAILED;
            $callFailedCode = self::CALL_STATUS_CODE__CANCELED;
        }

        // привязка к контакту, компании, сделке проводится автоматически битриксом при добавлении записи разговора
        $dateCreate = new \Bitrix\Main\Type\DateTime($callData['start_time'], "Y-m-d H:i:s");
        $incoming = $type == self::CALL_TYPE_NAME__INCOMING ? self::CALL_TYPE_CODE__INCOMING : self::CALL_TYPE_CODE__OUTBOUND;
        $callParams = [
            'CALL_ID' => $callData["id"],
            'CALL_START_TS' => $dateCreate->getTimestamp(),
            'INCOMING' => $incoming,
            'PORTAL_USER_ID' => $portalUserId,
            'PHONE_NUMBER' => $clientPhone,
            "CALL_DURATION" => $callData['talk_duration'],
            "CALL_STATUS" => $callStatus,
            "CALL_FAILED_CODE" => $callFailedCode,
            "CALL_CATEGORY" => 'external',
            "TRANSCRIPT_PENDING" => 'N',
            'PORTAL_NUMBER' => $staffPhone,
            'CALL_RECORD_ID' => '',
        ];
        \CVoxImplantHistory::Add($callParams);

        $addResult = \SB\HLBlock\UiscomCallRecord::add([
            "UF_CALL_TIME" => $dateCreate,
            'UF_CALL_ID' => $callData["id"],
            'UF_RECORD_IDS' => $recordIds,
            'UF_RECORD_ACCEPTED' => 0,
            'UF_CRM_OBJECT' => $CrmEntityId
        ]);
        if ($recordIds) {
            self::importRecord($addResult->getId(), $recordIds, $callData["id"], $CrmEntityId);
        }
    }

    public static function importRecords($recordsData)
    {
        Loader::includeModule('voximplant');
        foreach ($recordsData as $recordData) {
            if ($recordData['UF_RECORD_IDS']) {
                self::importRecord($recordData['ID'], $recordData['UF_RECORD_IDS'], $recordData['UF_CALL_ID'], $recordData['UF_CRM_OBJECT']);
            }
        }
    }

    public static function importRecord($rowId, $recordIds, $callId, $crmEntityId)
    {
        $recNum = 1;
        $additionalRecords = [];
        foreach ($recordIds as $recordId) {
            $recordFileId = self::saveRecordFromUiscom($recordId, $callId);
            if (!$recordFileId) {
                return false;
            }
            if ($recNum == 1) {
                \CVoxImplantCrmHelper::AttachRecordToCall([
                    'CALL_ID' => $callId,
                    'CALL_RECORD_ID' => $recordFileId, // нужно передавать ID файла из b_file
                ]);
                self::saveCallRecord($callId, $recordFileId);
            }

            $additionalRecords[] = $recordFileId;

            $recNum++;
        }

        $data = ['UF_RECORD_ACCEPTED' => 1];
                \SB\HLBlock\UiscomCallRecord::update($rowId, $data);

        $commenttext="";
        if (count($additionalRecords) > 1 &&  $crmEntityId) {
            $crmEntity = explode('_', $crmEntityId);
            $recordCounter=0;
            foreach ($additionalRecords as $additionalRecord) {
                $fileArray=\CFile::GetFileArray($additionalRecord);
                $recordCounter++;
                $commenttext.=PHP_EOL." [url=".$fileArray["SRC"]."]Запись № $recordCounter"."[/url]";
                }
        }
        if ($commenttext) {
                $arrComment = [
                    'TEXT' => "Дополнительные записи разговора $commenttext",
                    'AUTHOR_ID' => \SB\Defines::DMITRIY_TZAREV_USER_ID, // Уникальный пользователь
                    'BINDINGS' => [['ENTITY_TYPE_ID' => $crmEntity[0] == 'C' ? \CCrmOwnerType::Contact : \CCrmOwnerType::Company, 'ENTITY_ID' => intval($crmEntity[1])]]
                ];
                \Bitrix\Crm\Timeline\CommentEntry::create($arrComment);
            }

    }

    public static function saveRecordFromUiscom($callRecordId, $callId)
    {
        $recordUrl = "https://app.comagic.ru/system/media/talk/$callId/$callRecordId/";
        try {
            $recordFile = \CFile::MakeFileArray($recordUrl);
            if (is_array($recordFile) && $recordFile['size'] && $recordFile['size'] > 0) {
                $recordFile = array_merge($recordFile, array('MODULE_ID' => 'voximplant'));
                $recordFile['name'] = \Bitrix\Main\Security\Random::getString(32) . '.mp3';
                $fileID = \CFile::SaveFile($recordFile, 'voximplant/uiscom');
            }
        } catch (\Exception $e) {
        }

        return $fileID ?? null;
    }

    public static function saveCallRecord($callID, $recordID)
    {
        if ($recordID > 0) {
            $connection = \Bitrix\Main\Application::getConnection();

            $sql = 'SELECT ID, CALL_ID, CALL_RECORD_ID
                FROM b_voximplant_statistic 
                WHERE CALL_ID = "%s"';
            $sql = sprintf($sql,
                $callID
            );
            $resSQL = $connection->query($sql);
            if ($entity = $resSQL->fetch()) {
                if ($entity['CALL_RECORD_ID'] > 0) {
                    return false;
                } else {
                    $sql = 'UPDATE b_voximplant_statistic
                        SET CALL_RECORD_ID = "%s" 
                        WHERE ID = "%s"';
                    $sql = sprintf($sql,
                        $recordID,
                        $entity['ID']
                    );
                    $resSQL = $connection->query($sql);
                    return true;
                }
            }
        }
    }
}
