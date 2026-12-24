<?php


class AfwLimeHelper
{
    private static $arrayTemplates = [];
    private static $arraySurveyRecords = [];
    /**
     * @param int $nb_attributes, 
     * @param array $request, 
     * @param array $skip_attributes_arr
     */
    private static function attributeNameAndValues($nb_attributes, $request, $skip_attributes_arr)
    {
        $names = "";
        $values = "";
        $attribute_names_set_values = "";
        for ($a = 1; $a <= $nb_attributes; $a++) {
            if (!in_array($a, $skip_attributes_arr)) {
                $names .= "attribute_$a, ";
                $vv = $request["attribute_$a"];
                $values .= "'$vv', ";
                $attribute_names_set_values .= ", attribute_$a='$vv'";
            }
        }

        return [$names, $values, $attribute_names_set_values];
    }



    /**
     * @param int $crm_survey_id
     */
    public static function getSurveyRecord($crm_survey_id, $lang = 'ar')
    {
        if(!self::$arraySurveyRecords[$crm_survey_id][$lang]) {
            $sqlSurveyRecord = "select surveyls_title as title,surveyls_description as description 
                from survey.lime_surveys_languagesettings 
                where surveyls_survey_id = $crm_survey_id and surveyls_language='$lang';";



            self::$arraySurveyRecords[$crm_survey_id][$lang] = AfwDatabase::db_recup_row($sqlSurveyRecord, true, true, "limesurvey");
        }
        return self::$arraySurveyRecords[$crm_survey_id][$lang];
    }


    

     /**
     *  
     * @param int $crm_survey_id
     * @param array $token
     */
    public static function getResponseRecord($crm_survey_id, $token)
    {
        $sql_check_token_have_response = "select * from survey.lime_survey_$crm_survey_id 
                where token='$token'";
        return AfwDatabase::db_recup_row($sql_check_token_have_response, true, true, "limesurvey");
    }

    /**
     *  
     * @param int $crm_survey_id
     * @param array $decodeAttributesArr 
     * @param array $token
     */
    public static function getTokenRecord($crm_survey_id, $decodeAttributesArr, $token)
    {
        $attribs = "";
        foreach ($decodeAttributesArr as $attribute_code => $attribute_name) {
            $attribs .= "$attribute_code as $attribute_name, ";
        }

        $sql_check_mpid_already_have_token = "select $attribs tid, 
                    firstname, lastname, email, token, sent, remindersent, remindercount
                from survey.lime_tokens_$crm_survey_id 
                where token='$token'";



        return AfwDatabase::db_recup_row($sql_check_mpid_already_have_token, true, true, "limesurvey");
    }


    /**
     * @param array $request, 
     * @param bool $debugg, 
     * @param array $decodeAttributesArr
     */

    public static function create_participant_token($request, $debugg, $decodeAttributesArr, $token_already_exists_update=true)
    {
        $warning = "";
        $nb_attributes = $request["nb_attributes"];
        $mandatory_attributes = $request["mandatory_attributes"];
        $skip_attributes = $request["skip_attributes"];
        $mandatory_attributes_arr = explode(",", $mandatory_attributes);
        $skip_attributes_arr = explode(",", $skip_attributes);
        if (!$nb_attributes) $nb_attributes = 0;
        list($attribute_names, $attribute_values, $attribute_names_set_values) = self::attributeNameAndValues($nb_attributes, $request, $skip_attributes_arr);
        $crm_survey_id = $request["crm_survey_id"];
        if (!$crm_survey_id) {
            $message = "crm_survey_id is mandatory and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }
        $firstname_value = $request["first_name_ar"];
        if (!$firstname_value) {
            $message = "first_name_ar is mandatory and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }
        $lastname_value = $request["last_name_ar"];
        if (!$lastname_value) {
            $message = "last_name_ar is mandatory and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }


        if ($request["send_email_invitation"]) {
            $email_value = $request["email"];
            if (!$email_value) {
                $message = "email is mandatory and not defined in your request";
                $warning = "your request array : " . var_export($request, true);
                return ['success' => false, 'message' => $message, 'warning' => $warning];
            }


            if (!AfwFormatHelper::isCorrectEmailAddress($email_value)) {
                $message = "$email_value is not valid email address ! ";
                return ['success' => false, 'message' => $message, 'warning' => $warning];
            }
        }

        if (!$request["unique_index"]) $request["unique_index"] = "mpid";
        $unique_index = $request["unique_index"];

        $unique_index_value  = $request[$unique_index];
        if (is_integer($unique_index_value)) $mpid_value = $unique_index_value;
        else $mpid_value = date("His");
        if (!$unique_index_value) {
            $unique_index_name = $decodeAttributesArr[$unique_index];
            $message = "$unique_index attribute ($unique_index_name) is mandatory (UK Field) and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }

        foreach ($mandatory_attributes_arr as $mandatory_attribute) {
            $attribute_code = "attribute_$mandatory_attribute";
            $attribute_name = $decodeAttributesArr[$attribute_code];
            if ($mandatory_attribute and (!$request[$attribute_code])) {

                $message = "$attribute_code ($attribute_name) is required and not defined";
                $warning = "your request array : " . var_export($request, true);
                return ['success' => false, 'message' => $message, 'warning' => $warning];
            }

            if (isset($request["enum_attributes"][$mandatory_attribute])) {
                $enum_values = $request["enum_attributes"][$mandatory_attribute];
                if (!in_array($request[$attribute_code], array_keys($enum_values))) {
                    $message = "$attribute_code ($attribute_name) has invalid value : " . $request[$attribute_code] . " and should be one of : " . var_export($enum_values, true);
                    $warning = "your request array : " . var_export($request, true);
                    return ['success' => false, 'message' => $message, 'warning' => $warning];
                }
            }
        }



        $email_mandatory = isset($request["email_mandatory"]) ? $request["email_mandatory"] : true;
        $email_value = $request["email"];
        if ($email_mandatory and !$email_value) {
            $message = "email is required to be defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }

        $language_value = "ar";


        $sql_check_mpid_already_have_token = "select max(token) as token from survey.lime_tokens_$crm_survey_id where $unique_index='$unique_index_value'";
        $token_already_exists = AfwDatabase::db_recup_value($sql_check_mpid_already_have_token, true, true, "limesurvey", "token");

        if ($token_already_exists) {
            if($token_already_exists_update) {
                $sql_update_survey_token = "update survey.lime_tokens_$crm_survey_id set firstname = _utf8'$firstname_value', lastname = _utf8'$lastname_value', email='$email_value',language='$language_value' $attribute_names_set_values where $unique_index='$unique_index_value'";
                list($result, $project_link_name, $row_count, $affected_row_count) = AfwDatabase::db_query($sql_update_survey_token, true, true, "limesurvey");
            }
            
            $message = self::getUrlForParticipantWithToken($crm_survey_id, $token_already_exists);
            if ($debugg) $warning = "$sql_check_mpid_already_have_token has gived that the token '$token_already_exists' already exists";
            return ['success' => true, 'token' => $token_already_exists, 'case' => 'token exists and updated', 'message' => $message, 'warning' => $warning, 'action' => 'updated'];
        }


        do {
            $rand = rand(1, 1000);
            $token = substr(md5($rand . trim($firstname_value) . trim($lastname_value) . trim($email_value) . $mpid_value), 0, 15);

            $sql_check_token_already_used = "select max(mpid) as mpid from survey.lime_tokens_$crm_survey_id where token='$token'";
            $token_already_used = AfwDatabase::db_recup_value($sql_check_token_already_used, true, true, "limesurvey", "mpid");
        } while ($token_already_used);

        // token valid from yesterday
        $validfrom = AfwDateHelper::shiftGregDate('', -1);

        $sql_migrate_to_survey_system = "insert into survey.lime_tokens_$crm_survey_id(token,firstname,lastname,email,emailstatus,language,mpid,
                    $attribute_names validfrom, usesleft)
                values('$token', _utf8'$firstname_value', _utf8'$lastname_value','$email_value','OK','$language_value', '$mpid_value',
                    $attribute_values '$validfrom',40)";



        list($result, $project_link_name, $row_count, $affected_row_count) = AfwDatabase::db_query($sql_migrate_to_survey_system, true, true, "limesurvey");
        if ($affected_row_count > 0) {
            $warning = "SQL of new token was : $sql_migrate_to_survey_system";
            $message = self::getUrlForParticipantWithToken($crm_survey_id, $token);
            return ['success' => true, 'token' => $token, 'case' => 'new token inserted', 'message' => $message,  'warning' => $warning, 'action' => 'inserted'];
        } else {
            $warning = "SQL : $sql_migrate_to_survey_system has failed try it manually";
            $message = "Failed when creating your token record";
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }
    }


    /**
     * @param int $crm_survey_id
     * @param string $token
     */
    public static function getUrlForParticipantWithToken($crm_survey_id, $token, $prefix = "You can try the following url : ")
    {
        $company = AfwSession::currentCompany();
        $lime_url_default = "https://survey.$company.gov.sa/limesurvey";
        $lime_url = AfwSession::config("lime-url", $lime_url_default);
        return $prefix . $lime_url . "/index.php/$crm_survey_id?token=$token";
    }

    /**
     * @param array $request
     * @param string $lang
     */
    public static function sendEmailParticipantInvitation($request, string $template_invitation_file_full_path, $lang)
    {
        $crm_survey_id = $request["crm_survey_id"];
        if (!$crm_survey_id) {
            $message = "crm_survey_id is mandatory and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }

        if (!self::$arrayTemplates[$template_invitation_file_full_path]) self::$arrayTemplates[$template_invitation_file_full_path] = require($template_invitation_file_full_path);
        list($template_subject, $template_body) = self::$arrayTemplates[$template_invitation_file_full_path];

        if (!$request["unique_index"]) $request["unique_index"] = "mpid";
        $unique_index = $request["unique_index"];
        $unique_index_value  = $request[$unique_index];
        $email = $request["email"];
        $to_email_arr = [];
        // $to_email_arr[] = "rboubaker@tvtc.gov.sa";
        $to_email_arr[] = $email;
        $subject = AfwStringHelper::fillTextTemplate($template_subject, $request);
        $bodyHtml = AfwStringHelper::fillTextTemplate($template_body, $request);

        $res = UfwMailer::htmlSimpleMail("afw-lime", "tkt-$unique_index_value", $to_email_arr, $subject, $bodyHtml, $lang);

        return $res;
    }


    public static function sendSmsParticipantInvitation(array $request, string $template_invitation_file_full_path, string $lang)
    {
        $crm_survey_id = $request["crm_survey_id"];
        if (!$crm_survey_id) {
            $message = "crm_survey_id is mandatory and not defined";
            $warning = "your request array : " . var_export($request, true);
            return ['success' => false, 'message' => $message, 'warning' => $warning];
        }

        if (!self::$arrayTemplates[$template_invitation_file_full_path]) self::$arrayTemplates[$template_invitation_file_full_path] = require($template_invitation_file_full_path);
        $template_sms = self::$arrayTemplates[$template_invitation_file_full_path];

        if (!$request["unique_index"]) $request["unique_index"] = "mpid";
        $unique_index = $request["unique_index"];
        $unique_index_value  = $request[$unique_index];
        $customer_mobile = $request["mobile"];
        if ($request["simulation_mobile"]) $customer_mobile = $request["simulation_mobile"];

        if ($customer_mobile) $customer_mobile = AfwFormatHelper::formatMobile($customer_mobile);
        $customer_mobile_correct = AfwFormatHelper::isCorrectMobileNum($customer_mobile);
        $res = [];
        if ($customer_mobile and $customer_mobile_correct) {
            $sms_body = AfwStringHelper::fillTextTemplate($template_sms, $request);
            list($sms_ok, $sms_info, $details) = UfwSmsSender::sendSMS($customer_mobile, $sms_body, "utf-8", $throw_error = false);
            $res['sms_body'] = $sms_body;
            $res['success'] = $sms_ok;
            $res['message'] = $sms_info;
            $res['details'] = $details;
        } else {
            $res['success'] = false;
            $res['message'] = "This customer does not have correct mobile number";
            $res['details'] = "[unique_index=$unique_index value=$unique_index_value] [mobile=$customer_mobile] request=" . var_export($request, true);
        }





        return $res;
    }

    public static function notificationDone(array $request, string $token)
    {
        $sentence = "sent='Y'";

        if ($request["send_email_reminder"] or $request["send_sms_reminder"]) {
            $sentence .= ", remindersent='Y', remindercount = remindercount+1";
        }

        if (!$request["unique_index"]) $request["unique_index"] = "mpid";
        $unique_index = $request["unique_index"];
        $unique_index_value  = $request[$unique_index];
        $crm_survey_id = $request["crm_survey_id"];

        $sql_update_survey_token = "update survey.lime_tokens_$crm_survey_id set $sentence
         where $unique_index='$unique_index_value' and token='$token'";

        list($result, $project_link_name, $row_count, $affected_row_count) = AfwDatabase::db_query($sql_update_survey_token, true, true, "limesurvey");

        return $affected_row_count;
    }

    public static function notificationAllowed(array $request, string $token)
    {
        $notificationType = 'invitation';

        if ($request["send_email_reminder"] or $request["send_sms_reminder"]) {
            $notificationType = 'reminder';
        }

        $response_row = self::getResponseRecord($request["crm_survey_id"], $token);
        if($response_row and $response_row['id']) {
            $not_allowed_reason = 'العميل شارك في الاستبانة';
            return [false, $not_allowed_reason];
        }
        

        $token_row = self::getTokenRecord($request["crm_survey_id"], [], $token);
        if ($token_row['sent'] == 'N') return [true, ""];
        $not_allowed_reason = 'invitation sent'; 
        if (!isset($request['max_reminder'])) $request['max_reminder'] = 3;
        if ($notificationType == 'reminder') {
            if (($token_row['remindercount'] < $request['max_reminder'])) return [true, ""];
            else {
                $reminder_reason = '';
                if ($token_row['remindercount']) $reminder_reason .= ' reminder sent ' . $token_row['remindercount'] . ' time(s)';
                if ($request['max_reminder']) $reminder_reason .= ' reminder authorized ' . $request['max_reminder'] . ' time(s)';
                else $reminder_reason .= ' reminder not authorized';
            }

            $not_allowed_reason .= ' and ' . $reminder_reason;
        }

        return [false, $not_allowed_reason];
    }

    public static function send_notification(array $request, array $decodeAttributesArr, string $token, array $notification_templates, $lang = 'ar')
    {
        $return = [];


        $token_row = self::getTokenRecord($request["crm_survey_id"], $decodeAttributesArr, $token);
        $survey_row = self::getSurveyRecord($request["crm_survey_id"], $lang);
        $token_row["crm_survey_id"] = $request["crm_survey_id"];
        $token_row["unique_index"] = $request["unique_index"];
        $token_row["mobile"] = $request["mobile"];
        $token_row["simulation_mobile"] = $request["simulation_mobile"];
        $token_row["SURVEYNAME"] = $survey_row["title"];
        $token_row["SURVEYDESCRIPTION"] = $survey_row["description"];
        $token_row["SURVEYURL"] = self::getUrlForParticipantWithToken($request["crm_survey_id"], $token, "");

        if ($request["send_email_invitation"]) {
            $template_invitation_file_full_path = $notification_templates['email_invitation'];
            if ($template_invitation_file_full_path) {
                $res = self::sendEmailParticipantInvitation($token_row, $template_invitation_file_full_path, $lang);
                $return['email_invitation'] = ['result' => $res, 'path' => $template_invitation_file_full_path, 'tpl-tokens' => $token_row];
            }
        }

        if ($request["send_email_reminder"]) {
            $template_invitation_file_full_path = $notification_templates['email_reminder'];
            if ($template_invitation_file_full_path) {
                $res = self::sendEmailParticipantInvitation($token_row, $template_invitation_file_full_path, $lang);
                $return['email_reminder'] = ['result' => $res, 'path' => $template_invitation_file_full_path, 'tpl-tokens' => $token_row];
            }
        }

        if ($request["send_sms_invitation"]) {
            $template_invitation_file_full_path = $notification_templates['sms_invitation'];
            if ($template_invitation_file_full_path) {
                $res = self::sendSmsParticipantInvitation($token_row, $template_invitation_file_full_path, $lang);
                $return['sms_invitation'] = ['result' => $res, 'path' => $template_invitation_file_full_path, 'tpl-tokens' => $token_row];
            }
        }

        if ($request["send_sms_reminder"]) {
            $template_invitation_file_full_path = $notification_templates['sms_reminder'];
            if ($template_invitation_file_full_path) {
                $res = self::sendSmsParticipantInvitation($token_row, $template_invitation_file_full_path, $lang);
                $return['sms_reminder'] = ['result' => $res, 'path' => $template_invitation_file_full_path, 'tpl-tokens' => $token_row];
            }
        }

        return $return;
    }
}
