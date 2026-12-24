<?php

// use function Matrix\antidiagonal;

class AfwPrevilegeHelper
{
    // هنا نتكلم  عن البيانات في العمود بحسب السجل
    public static final function dataAttributeCanBeDisplayedForUser(
        AFWObject &$object,
        string $attribute,
        Auser $auser,
        string $mode,
        string $structure
    ) {
        // until we develop an optimized use of $mode-UGROUPS 
        // we will always authorize 
        return $structure;

        $mode = strtoupper($mode);

        if (!$structure) {
            $structure = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $structure = AfwStructureHelper::repareMyStructure($object, $structure, $attribute);
        }

        $ugroups = $structure["$mode-UGROUPS"];

        if ($auser and $ugroups) {
            $auser_belong_to_ugroups = $auser->i_belong_to_one_of_ugroups(
                $ugroups,
                $object
            );
        }

        // if(($attribute=="idn") and ($auser->getId()==621)) die("this=$object, mode=$mode, auser=$auser, ugroups = ".var_export($ugroups,true)." -> auser_belong_to_ugroups=$auser_belong_to_ugroups");
        ($canDisplay = !$ugroups) or $auser_belong_to_ugroups;

        return $canDisplay ? $structure : false;
    }

    // 
    /**
     * keyIsToDisplayForUser
     * هنا نتكلم عن العمود ككل وليس البيانات في العمود بحسب السجل
     * Here we are talking about the column as a whole, 
     * not the data in the column per record.
     * @param AFWObject $object
     * @param string $key
     * @param Auser $auser
     * 
     * @return array|boolean  (structure array if can display|false otherwise)
     */
    public static final function keyIsToDisplayForUser($object, $key, $auser, $mode = 'DISPLAY')
    {
        $mode = strtoupper($mode);
        $mode_code = $mode;
        if ($mode == 'DISPLAY') {
            $mode_code = 'SHOW';
        }
        $structure = AfwStructureHelper::getStructureOf($object, $key);

        $moduleCode = $object->getMyModule();

        if ($structure['MINIBOX']) {
            $structure['SHOW'] = true;
        }

        global $display_in_edit_mode;
        if ($display_in_edit_mode['*'] and $structure['SHOW']) {
            if (
                !$structure['EDIT'] and
                $structure['CATEGORY'] != 'FORMULA' and
                $structure['TYPE'] != 'PK'
            ) {
                $structure['EDIT'] = true;
                $structure['READONLY'] = 'EDIT=false+SHOW=true';
            }
        }
        $user_can_see_attribute =
            ((!$structure["$mode-BFS"] or
                $auser and
                $auser->i_have_one_of_bfs($structure["$mode-BFS"], $moduleCode)) and
                (!$structure["$mode-ROLES"] or
                    $auser and
                    $auser->i_have_one_of_roles($structure["$mode-ROLES"])));

        return ($user_can_see_attribute and
            ($structure["$mode-BFS"] or
                $structure["$mode_code-BFS"] or
                $structure["$mode-ROLES"] or
                $structure["$mode_code-ROLES"] or
                $structure[$mode] or
                $structure[$mode_code] or
                ($structure["$mode_code-ADMIN"] and $auser and $auser->isAdmin()) or
                ($object->arr_erros['all'][$key] and $structure["$mode_code-ERROR"])))
            ? $structure
            : false;
    }

    public static final function getReasonAttributeNotRetrievableOrRetrievable(
        AFWObject &$object,
        string $attribute,
        $mode = 'display',
        $lang = 'ar',
        $all = false,
        $desc = null
    ) {
        $attributeIsToDisplayForMe = $attributeIsToDisplayForAll = AfwPrevilegeHelper::keyIsToDisplayForUser(
            $object,
            $attribute,
            null
        );

        if (!$attributeIsToDisplayForMe) {
            $objme = AfwSession::getUserConnected();
            $attributeIsToDisplayForMe = AfwPrevilegeHelper::keyIsToDisplayForUser(
                $object,
                $attribute,
                $objme
            );
        }
        if (!$attributeIsToDisplayForMe) {
            return "when I can't see attribute $attribute how can I retrieve it";
        }

        $RETRIEVE_LANG = 'RETRIEVE-' . strtoupper($lang);

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        $is_force_retrieve =
            ($object->force_retrieve_cols and
                is_array($object->force_retrieve_cols) and
                in_array($attribute, $object->force_retrieve_cols));

        $is_general_retrieve =
            (isset($desc['RETRIEVE']) and $desc['RETRIEVE'] or
                isset($desc[$RETRIEVE_LANG]) and $desc[$RETRIEVE_LANG]);

        $retForMode = self::isRetrieveColForMode(
            $object,
            $attribute,
            $mode,
            $lang,
            $all,
            $desc
        );

        $generalRetrieveModeAllowed =
            ($retForMode == 'W' and
                (($mode == 'display' or !$mode) and $is_general_retrieve));

        $reason =
            "retForMode($attribute, $mode)=[$retForMode] generalRetrieveModeAllowed = ($generalRetrieveModeAllowed) is_force_retrieve=($is_force_retrieve) this->force_retrieve_cols = " .
            var_export($object->force_retrieve_cols, true);

        return [$reason, $desc];
    }



    /**
     * getExcelCols
     * return array of columns for excel export
     * @return array
     */

    public static final function getExcelCols(AFWObject &$object, $lang = 'ar')
    {

        $objme = AfwSession::getUserConnected();
        $all_nom_cols = $object->getAllAttributes();

        $cols_excel = [];

        foreach ($all_nom_cols as $nom_col) {
            $desc = AfwStructureHelper::getStructureOf($object, $nom_col);

            if (AfwPrevilegeHelper::keyIsToDisplayForUser($object, $nom_col, $objme)) {
                if ($desc['EXCEL'] or (!isset($desc['EXCEL']) && $desc['RETRIEVE']))
                    $cols_excel[] = $nom_col;
            }
        }

        return $cols_excel;
    }


    /**
     * getAuditCols
     * for mode audit get retrieve columns
     * @param AFWObject $object
     * @param string $agroup
     * @param string $fields
     * @return array
     */

    public static final function getAuditCols(
        $object,
        $agroup,
        $fields,
        $lang = 'ar',
        $type = 'all'
    ) {
        $tableau = [];
        $tableau_final = [];
        $db_struct_all = $object->getAllMyDbStructure();

        foreach ($db_struct_all as $attribute => $descAttr) {
            if (!$descAttr['AGROUP']) $descAttr['AGROUP'] = $descAttr['FGROUP'];
            if (!$descAttr['AGROUP']) $descAttr['AGROUP'] = 'all';
            if (($fields == 'all') or AfwPrevilegeHelper::isAuditCol($object, $attribute, $lang, $descAttr)) {
                if (true) {
                    $take = false;
                    if ($type == 'all') {
                        $take = true;
                    } else {
                        // if(!$descAttr) $descAttr = AfwStructureHelper::getStructureOf($object,$attribute);
                        if ($descAttr['TYPE'] == $type) {
                            $take = true;
                        }
                    }

                    $takeFilter = (($agroup == 'all') or ($descAttr['AGROUP'] == $agroup));

                    if ($take and $takeFilter) {
                        if ($descAttr["AUDIT_LAST"]) $tableau_final[] = $attribute;
                        else $tableau[] = $attribute;
                    }
                }
            }
        }

        $tableau = array_merge($tableau, $tableau_final);
        /*
        if(static::$TABLE=="practice")
        {
            $message = "tableau = ".var_export($tableau,true);
            throw new AfwRuntimeException("get Audit Cols : debugg : $message");
        }
        */
        return $tableau;
    }

    /**
     * getRetrieveCols
     * for display mode get retrieve columns
     * @param AFWObject $object
     * @return array
     */

    public static final function getRetrieveCols(
        $object,
        $mode = 'display',
        $lang = 'ar',
        $all = false,
        $type = 'all',
        $debugg = false,
        $hide_retrieve_cols = null,
        $force_retrieve_cols = null,
        $category = 'all'
    ) {
        if (!$hide_retrieve_cols and !$force_retrieve_cols) {
            list(
                $hide_retrieve_cols,
                $force_retrieve_cols,
            ) = $object->setSpecialRetrieveCols();
        }

        // die("setSpecialRetrieveCols returned hide_retrieve_cols = ".var_export($hide_retrieve_cols,true).", force_retrieve_cols = ".var_export($force_retrieve_cols,true));
        $tableau = [];
        $tableau_final = [];
        $db_struct_all = $object->getAllMyDbStructure();

        foreach ($db_struct_all as $attribute => $descAttr) {
            if (AfwPrevilegeHelper::isRetrieveCol($object, $attribute, $mode, $lang, $all, $descAttr, $force_retrieve_cols)) {
                if (
                    !$hide_retrieve_cols or
                    !is_array($hide_retrieve_cols) or
                    !count($hide_retrieve_cols) or
                    !in_array($attribute, $hide_retrieve_cols)
                ) {
                    // debugg why $attribute is shown when it should be hidden
                    // if($attribute=="man" and $hide_retrieve_cols) throw new AfwRuntimeException("$attribute is not in hide_retrieve_cols = ".var_export($hide_retrieve_cols,true));
                    $take = false;
                    if ($type == 'all') {
                        $take = true;
                    } else {
                        // if(!$descAttr) $descAttr = AfwStructureHelper::getStructureOf($object,$attribute);
                        if ($descAttr['TYPE'] == $type) {
                            $take = true;
                        }
                    }

                    $takeCateg = false;
                    if ($category == 'all') {
                        $takeCateg = true;
                    } else {
                        // if(!$descAttr) $descAttr = AfwStructureHelper::getStructureOf($object,$attribute);
                        if ($descAttr['CATEGORY'] == $category) {
                            $takeCateg = true;
                        } elseif ((!$descAttr['CATEGORY']) and ($category == "empty")) {
                            $takeCateg = true;
                        }
                    }

                    if ($take and $takeCateg) {
                        if ($descAttr["RETRIEVE_LAST"]) $tableau_final[] = $attribute;
                        else $tableau[] = $attribute;
                    }
                }
                if ($debugg) {
                    // list($AttributeRetrievableWhy, $descAttr2)  = AfwPrevilegeHelper::getReasonAttributeNotRetrievableOrRetrievable($object, $attribute);
                    // if($attribute == "currentRequests") die("$attribute is RetrieveCol in mode $mode reason=$AttributeRetrievableWhy descAttr2=".var_export($descAttr2,true));
                }
            } elseif ($debugg) {
                // list($AttributeNotRetrievableWhy, $descAttr2)  = AfwPrevilegeHelper::getReasonAttributeNotRetrievableOrRetrievable($object, $attribute);
                // if($attribute == "ongoing_requests_count") die("$attribute is not RetrieveCol in mode $mode reason=$AttributeNotRetrievableWhy descAttr2=".var_export($descAttr2,true));
            }
        }

        $tableau = array_merge($tableau, $tableau_final);
        /*
        if(static::$TABLE=="practice")
        {
            $message = "tableau = ".var_export($tableau,true);
            throw new AfwRuntimeException("get RetrieveCols : debugg : $message");
        }
        */
        return $tableau;
    }


    public static final function prepareAfwTokens(
        AFWObject &$object,
        string $text_to_decode,
        $lang = 'ar',
        $trad_erase = [],
        $token_arr = [],
        $toLower = false,
        $fieldsTokenAlways = false,
    ) {

        //throw new AfwRuntimeException("token_arr = ".var_export($token_arr,true)." text_to_decode=$text_to_decode");
        if (is_array($object->otherTokens)) {
            foreach ($object->otherTokens as $tok => $tok_val) {
                $token_arr["[$tok]"] = $tok_val;
            }
        }
        $token_arr['[LANG]'] = $lang;
        $token_arr['[OBJECT_ID]'] = $object->getId();
        $token_arr['[OBJECT_DISPLAY]'] = $object->getDisplay($lang);
        $token_arr['[OBJECT_WIDE_DISPLAY]'] = $object->getWideDisplay($lang);
        $token_arr['[OBJECT_SHORT_DISPLAY]'] = $object->getShortDisplay($lang);
        $token_arr['[OBJECT_NODE_DISPLAY]'] = $object->getNodeDisplay($lang);
        $token_arr['[OBJECT_RETRIEVE_DISPLAY]'] = $object->getRetrieveDisplay(
            $lang
        );
        if (strpos($text_to_decode, '[ADMIN_START]') !== false) {
            $objme = AfwSession::getUserConnected();
            if ($objme and $objme->isAdmin()) {
                $token_arr['[ADMIN_START]'] = '';
                $token_arr['[ADMIN_END]'] = '';
            } else {
                $token_arr['[ADMIN_START]'] = '<!-- ';
                // if($objme) $token_arr["[ADMIN_START]"] .= "because ".$objme->getDisplay($lang)." id = " .$objme->getId()." is not admin";
                $token_arr['[ADMIN_END]'] = ' -->';
            }
        }

        if (strpos($text_to_decode, '[OBJECT_ERRORS]') !== false) {
            list($is_ok, $dataErr) = $object->isOk($force = true, true);
            if ($is_ok) {
                $token_arr['[ERROR_STATUS]'] = 'ok';
                $token_arr['[OBJECT_ERRORS]'] = '';
                $token_arr['[OBJECT_ERRORS_START]'] = '<!-- ';
                $token_arr['[OBJECT_ERRORS_END]'] = ' -->';
            } else {
                $errors_html = implode("<br>\n", $dataErr);
                $errors_html = trim($errors_html, "<br>\n");
                $token_arr['[ERROR_STATUS]'] = 'err';
                $token_arr['[OBJECT_ERRORS]'] = $errors_html;
                $token_arr['[OBJECT_ERRORS_START]'] = '';
                $token_arr['[OBJECT_ERRORS_END]'] = '';
            }
        } elseif (strpos($text_to_decode, '[ERROR_STATUS]') !== false) {
            if ($object->isOk($force = true)) {
                $token_arr['[ERROR_STATUS]'] = 'ok';
            } else {
                $token_arr['[ERROR_STATUS]'] = 'err';
            }
        }

        $object_db_structure = $object::afwDbStructure(
            $return_type = 'structure',
            $attribute = 'all'
        );

        $token_data_no_icons = "";
        $token_full_date = "";
        $token_to_translate = "";
        $token_medium_date = "";

        foreach ($object_db_structure as $fieldname => $struct_item) {
            if (!$struct_item["NEVER-TOKEN"]) {
                $token_fcl = '[fcl:' . $fieldname . ']';

                $token_is = '[is:' . $fieldname . ']';
                $token_is_en = '[is-en:' . $fieldname . ']';
                $token_value = '[value:' . $fieldname . ']';
                $token_data = '[' . $fieldname . ']';
                $token_label = '[' . $fieldname . '_label]';
                $token_showme = '[' . $fieldname . '_showme]';

                if ($struct_item['TYPE'] == 'DATE') {
                    $token_full_date = '[' . $fieldname . '.full]';
                    $token_medium_date = '[' . $fieldname . '.medium]';
                }

                if ($struct_item['CATEGORY'] == 'ITEMS') {
                    $token_data_no_icons = '[' . $fieldname . '.no_icons]';
                }

                if ($struct_item['TO_TRANSLATE']) {
                    $token_to_translate = '[' . $fieldname . '.translate]';
                }

                if (($struct_item['TYPE'] == 'TEXT') and strpos($text_to_decode, $token_fcl) !== false) {
                    $token_fcl_val = AfwStringHelper::firstCharLower(
                        $object->getVal($fieldname)
                    );
                    $token_arr[$token_fcl] = $token_fcl_val;
                }

                if ($struct_item['TYPE'] == 'YN') {
                    if (($fieldsTokenAlways or (strpos($text_to_decode, $token_is) !== false))) {
                        $object_token_is_arr = $object->token_is_arr;
                        $object_token_not_is_arr = $object->token_not_is_arr;
                        $object_token_null_is_arr = $object->token_null_is_arr;

                        if (!$object_token_is_arr[$fieldname]) {
                            $object_token_is_arr[$fieldname] = 'YES';
                        }
                        if (!$object_token_not_is_arr[$fieldname]) {
                            $object_token_not_is_arr[$fieldname] = 'NO';
                        }
                        if (!$object_token_null_is_arr[$fieldname]) {
                            $object_token_null_is_arr[$fieldname] = 'NOT YET';
                        }

                        $field_val = $object->getVal($fieldname);
                        if ($field_val == 'Y') {
                            $token_is_val = $object->translateOperator(
                                $object_token_is_arr[$fieldname],
                                $lang
                            );
                        } elseif ($field_val == 'N') {
                            $token_is_val = $object->translateOperator(
                                $object_token_not_is_arr[$fieldname],
                                $lang
                            );
                        } else {
                            $token_is_val = $object->translateOperator(
                                $object_token_null_is_arr[$fieldname],
                                $lang
                            );
                        }

                        $token_arr[$token_is] = $token_is_val;
                    }

                    if ($fieldsTokenAlways or (strpos($text_to_decode, $token_is_en) !== false)) {
                        $object_token_is_en_arr = $object->token_is_en_arr;
                        $object_token_not_is_en_arr = $object->token_not_is_en_arr;
                        $object_token_null_is_en_arr = $object->token_null_is_en_arr;

                        if (!$object_token_is_en_arr[$fieldname]) {
                            $object_token_is_en_arr[$fieldname] = 'required'; // YES
                        }
                        if (!$object_token_not_is_en_arr[$fieldname]) {
                            $object_token_not_is_en_arr[$fieldname] = ''; // NO
                        }
                        if (!$object_token_null_is_en_arr[$fieldname]) {
                            $object_token_null_is_en_arr[$fieldname] = ''; // NOT-YET
                        }

                        $field_val = $object->getVal($fieldname);
                        if ($field_val == 'Y') {
                            $token_is_en_val = $object_token_is_en_arr[$fieldname];
                        } elseif ($field_val == 'N') {
                            $token_is_en_val = $object_token_not_is_en_arr[$fieldname];
                        } else {
                            $token_is_en_val = $object_token_null_is_en_arr[$fieldname];
                        }

                        $token_arr[$token_is_en] = $token_is_en_val;
                    }
                }


                if ($fieldsTokenAlways or (strpos($text_to_decode, $token_data) !== false)) {
                    // if($fieldname=="prices_buttons") AfwRunHelper::safeDie("this->tokens = ".var_export($object->tokens,true));
                    $struct_item['IN_TEMPLATE'] = true;
                    $token_arr[$token_data] = $object->showAttribute(
                        $fieldname,
                        $struct_item
                    );
                    // if($fieldname=="prices_buttons") AfwRunHelper::safeDie("token value of token $token_data = ".var_export($token_arr[$token_data],true));
                }

                if ($fieldsTokenAlways or (strpos($text_to_decode, $token_value) !== false)) {
                    $token_arr[$token_value] = $object->getVal($fieldname);
                }

                if (
                    $struct_item['CATEGORY'] == 'ITEMS' and
                    ($fieldsTokenAlways or strpos($text_to_decode, $token_data_no_icons) !== false)
                ) {
                    $struct_item['ICONS'] = false;
                    $token_arr[$token_data_no_icons] = $object->showAttribute(
                        $fieldname,
                        $struct_item
                    );
                    //die("token_arr[$token_data_no_icons] = this->showAttribute($fieldname, struct_item) with struct_item = ".var_export($struct_item,true)." = ".var_export($token_arr[$token_data_no_icons],true));
                }

                if ((strpos($text_to_decode, $token_showme) !== false)) {
                    $token_arr[$token_showme] = '';
                    $objToShowIt = $object->het($fieldname);
                    if ($objToShowIt) {
                        $token_arr[$token_showme] = $objToShowIt->showMe('', $lang);
                    }
                }

                if ($fieldsTokenAlways or (strpos($text_to_decode, $token_label) !== false)) {
                    $trad_col = $trad_erase[$fieldname];
                    if (!$trad_col) {
                        $trad_col = $object->getAttributeLabel($fieldname, $lang);
                    }

                    $token_arr[$token_label] = $trad_col;
                }

                if (
                    $struct_item['TYPE'] == 'DATE' and
                    ($fieldsTokenAlways or (strpos($text_to_decode, $token_full_date) !== false))
                ) {
                    $token_arr[$token_full_date] = $object->fullHijriDate($fieldname);
                }

                if (
                    $struct_item['TYPE'] == 'DATE' and
                    ($fieldsTokenAlways or (strpos($text_to_decode, $token_medium_date) !== false))
                ) {
                    $token_arr[$token_medium_date] = $object->mediumHijriDate(
                        $fieldname
                    );
                }

                if (
                    $struct_item['TO_TRANSLATE'] and
                    ($fieldsTokenAlways or (strpos($text_to_decode, $token_to_translate) !== false))
                ) {
                    $token_arr[$token_to_translate] = $object->translateValue(
                        $fieldname
                    );
                }
            }
        }
        if ($toLower) {
            foreach ($token_arr as $token => $token_value) {
                unset($token_arr[$token]);
                $token_arr[strtolower($token)] = $token_value;
            }
        }


        return $token_arr;
    }

    /**
     * @param AFWObject $object
     * @param string $attribute,
     */

    public static final function isAuditCol(
        &$object,
        $attribute,
        $lang = 'ar',
        $desc = null
    ) {
        // no need to audit PK it will never change
        if ($object->inPK($attribute)) return false;

        $attributeIsToDisplayForMe = $attributeIsToDisplayForAll = AfwPrevilegeHelper::keyIsToDisplayForUser(
            $object,
            $attribute,
            null
        );

        if (!$attributeIsToDisplayForMe) {
            $objme = AfwSession::getUserConnected();
            $attributeIsToDisplayForMe = AfwPrevilegeHelper::keyIsToDisplayForUser(
                $object,
                $attribute,
                $objme
            );
        }

        if (!$attributeIsToDisplayForMe) {
            return false;
        }

        if (!$lang) throw new AfwRuntimeException("lang param is required for isAuditCol method");
        $AUDIT_LANG = 'AUDIT-' . strtoupper($lang);

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        }

        return (isset($desc['AUDIT']) and $desc['AUDIT'] or
            isset($desc[$AUDIT_LANG]) and $desc[$AUDIT_LANG]);
    }

    /**
     * @param AFWObject $object
     * @param string $attribute,
     */

    public static final function isRetrieveCol(
        &$object,
        $attribute,
        $mode = 'display',
        $lang = 'ar',
        $all = false,
        $desc = null,
        $force_retrieve_cols = null
    ) {

        $attributeIsToDisplayForMe = $attributeIsToDisplayForAll = AfwPrevilegeHelper::keyIsToDisplayForUser(
            $object,
            $attribute,
            null
        );

        if (!$attributeIsToDisplayForMe) {
            $objme = AfwSession::getUserConnected();
            $attributeIsToDisplayForMe = AfwPrevilegeHelper::keyIsToDisplayForUser(
                $object,
                $attribute,
                $objme
            );
        }

        if (!$attributeIsToDisplayForMe) {
            return false;
        }
        if (!$lang) throw new AfwRuntimeException("lang param is required for isRetrieveCol method");
        $RETRIEVE_LANG = 'RETRIEVE-' . strtoupper($lang);

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        if (!$force_retrieve_cols) $force_retrieve_cols = $object->force_retrieve_cols;

        $is_force_retrieve =
            ($force_retrieve_cols and
                is_array($force_retrieve_cols) and
                in_array($attribute, $force_retrieve_cols));

        $is_general_retrieve =
            (isset($desc['RETRIEVE']) and $desc['RETRIEVE'] or
                isset($desc[$RETRIEVE_LANG]) and $desc[$RETRIEVE_LANG]);

        $retForMode = self::isRetrieveColForMode(
            $object,
            $attribute,
            $mode,
            $lang,
            $all,
            $desc
        );
        // if($is_general_retrieve) die("attribute=$attribute, retForMode=$retForMode, mode=$mode, is_force_retrieve=$is_force_retrieve");
        // if($attribute == "ongoing_requests_count") die("attribute=$attribute, retForMode=$retForMode, mode=$mode, is_force_retrieve=$is_force_retrieve, is_general_retrieve=$is_general_retrieve, this->force_retrieve_cols=".var_export($object->force_retrieve_cols,true));

        // rafik : @todo need more explanation
        $generalRetrieveModeAllowed =
            ($retForMode == 'W' and
                (($mode == 'display' or !$mode) and $is_general_retrieve));
        $return =
            ($retForMode == 'Y' or
                $generalRetrieveModeAllowed or
                $is_force_retrieve);

        /*
         if((static::$TABLE=="practice_vote") and ($attribute=="id"))
         {
        $message = "return = $return";
        $message .= "<br>desc[RETRIEVE] = ".$desc["RETRIEVE"];
        $message .= "<br>desc[$RETRIEVE_LANG] = $desc[$RETRIEVE_LANG]";
        $message .= "<br>retForMode = $retForMode";
        $message .= "<br>is_general_retrieve = $is_general_retrieve";
        throw new AfwRuntimeException("isRetrieveCol : debugg : $message");
         }
         */

        return $return;
    }


    // return Y : yes,
    //    N: no,
    //    W: undefined
    public static final function isRetrieveColForMode(
        AFWObject &$object,
        string $attribute,
        string $mode,
        $lang = 'ar',
        $all = false,
        $desc = null
    ) {
        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        

        if ($desc['ALL-RETRIEVE']) {
            return true;
        }
        $mode_up = strtoupper($mode);

        // @doc : to make the id or any other attribute is shown for qsearch with view TECH_FIELDS, just put "TECH_FIELDS-RETRIEVE" => true in structure of attribute
        //
        //if($mode_up=="TECH_FIELDS") echo("mode TECH_FIELDS : $attribute desc = ".var_export($desc,true)."<br><br><br>");
        if (
            $all and
            $desc['SHOW'] and
            !$desc['NO-RETRIEVE'] and
            strtoupper($desc['FGROUP']) == $mode_up
        ) {
            return true;
        }

        $retrieve_att = "$mode_up-RETRIEVE";
        if ($retrieve_att == 'DISPLAY-RETRIEVE') {
            $retrieve_att = 'RETRIEVE';
        }
        if ($retrieve_att == 'SEARCH-RETRIEVE') {
            $retrieve_att = 'RETRIEVE';
        }
        if ($retrieve_att == '-RETRIEVE') {
            $retrieve_att = 'RETRIEVE';
        }
        $retrieve_lang = "$retrieve_att-" . strtoupper($lang);

        if (!isset($desc[$retrieve_att]) and !isset($desc[$retrieve_lang])) {
            return 'W';
        }
        if (!$desc[$retrieve_att] and !$desc[$retrieve_lang]) {
            return 'N';
        }
        return 'Y';
    }


    public static final function getQsearchCols(AFWObject &$object)
    {
        $tableau = [];

        $FIELDS_ALL = $object->getAllAttributes();

        foreach ($FIELDS_ALL as $attribute) {
            if (AfwPrevilegeHelper::isQSearchCol($object, $attribute)) {
                $attribute_to_exclude = false;
                if (!$attribute_to_exclude) {
                    $tableau[] = $attribute;
                }
            }
        }
        return $tableau;
    }


    public static final function isImportantField(AFWObject &$object, string $fieldname, array $desc)
    {
        if (($desc['IMPORTANT'] == "HIGH") or ($desc['IMPORTANT'] == "NORMAL")) return true;
        if ((!$desc['IMPORTANT']) or ($desc['IMPORTANT'] == "IN") or ($desc['IMPORTANT'] == "MEDIUM")) {
            $uk_arr = $object->UNIQUE_KEY ? $object->UNIQUE_KEY : [];
            return ($desc['TYPE'] == 'PK' or $desc['PILLAR'] or $desc['POLE'] or in_array($fieldname, $uk_arr));
        }
        return false;
    }

    /**
     * @param AFWObject $object
     * @return array 
     * returns array containing list of important fields of this object
     */
    public static final function getAfwImportantFields(&$object)
    {
        $object_db_structure = $object::afwDbStructure(
            $return_type = 'structure',
            $attribute = 'all'
        );

        $data = [];

        foreach ($object_db_structure as $fieldname => $struct_item) {
            if (self::isImportantField($object, $fieldname, $struct_item)) {
                $data[] = $fieldname;
            }
        }

        return $data;
    }

    /**
     * @param AFWObject $object
     * @return array 
     * returns array key value containing list of values of important fields of this object
     */
    public static final function importants(&$object)
    {
        $ifields = $object->getAfwImportantFields();
        $result = [];
        foreach ($ifields as $ifield) {
            $result[$ifield] = $object->getVal($ifield);
        }

        return $result;
    }

    /**
     * @param AFWObject $object
     */
    public static final function getAllTextSearchableCols(&$object)
    {
        return AfwFrameworkHelper::getAllAttributesInMode(
            $object,
            'text-searchable',
            $step = 'all',
            $typeArr = ['ALL' => true],
            $submode = '',
            $for_this_instance = true,
            $translate = false,
            $translate_to_lang = 'ar',
            $implode_char = '',
            $elekh_nb_cols = 9999,
            $alsoAdminFields = false,
            $alsoTechFields = false,
            $alsoNAFields = true,
            $max_elekh_nb_chars = 9999,
            $alsoVirtualFields = true
        );
    }

    /**
     * @param AFWObject $object
     */
    public static final function getTextSearchableCols(&$object)
    {
        return AfwFrameworkHelper::getAllAttributesInMode($object, 'text-searchable');
    }

    /**
     * @param AFWObject $object
     */
    public static final function isTextSearchableCol(&$object, string $attribute, array $desc = [])
    {
        //$objme = AfwSession::getUserConnected();

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        // INTERNAL-QSEARCH means we search inside Text Searchable Cols inside the FK object
        return ($desc['TYPE'] == 'TEXT' or
            self::isInternalSearchableCol($object, $attribute, $desc)) and
            !$desc['TEXT-SEARCHABLE-SEPARATED'] and
            AfwPrevilegeHelper::isSearchCol($object, $attribute, $desc);
    }

    /**
     * @param AFWObject $object
     */
    public static final function isInternalSearchableCol(&$object, string $attribute, array $desc = [])
    {
        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }
        return $desc['TYPE'] == 'FK' and $desc['INTERNAL_QSEARCH'];
    }

    /**
     * @param AFWObject $object
     */    
    public static final function isSFilterCol(&$object, string $attribute, array $desc = [])
    {
        // $objme = AfwSession::getUserConnected();
        if (!$object->attributeIsApplicable($attribute)) return false;
        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }
        $can_sfilter = $desc['SFILTER'];
        $is_sfilterable =
            ($can_sfilter and
                ($desc['TYPE'] == 'PK' or
                    $desc['TYPE'] == 'FK' or
                    $desc['TYPE'] == 'ENUM' or
                    $desc['TYPE'] == 'YN' or
                    $desc['TYPE'] == 'DATE'
                ));
        // if($attribute=="academic_program_id") die("attribute $attribute is_searchable=$is_searchable, can_qsearch=$can_qsearch, is_qsearchable=$is_qsearchable, desc=".var_export($desc,true));
        $return = $is_sfilterable;
        return $return;
    }

    /**
     * @param AFWObject $object
     */    
    public static final function isQSearchCol(&$object, string $attribute, array $desc = [])
    {
        // $objme = AfwSession::getUserConnected();
        // @todo : this rule below is commented until review
        // this below rule should be reviewed because $object for Qsearch form is empty object and some attributes can be 
        // non applicable for empty object but any way we can search in database of filled objects
        // if (!$object->attributeIsApplicable($attribute)) return false;

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }
        $is_searchable = AfwPrevilegeHelper::isSearchCol($object, $attribute, $desc);
        $can_qsearch =
            ($desc['QSEARCH'] or
                !isset($desc['QSEARCH']) and $desc['SEARCH-BY-ONE']);
        $is_qsearchable =
            ($can_qsearch and
                (($desc['TYPE'] == 'PK' or
                    $desc['TYPE'] == 'FK' or
                    $desc['TYPE'] == 'ENUM' or
                    $desc['TYPE'] == 'YN' or
                    $desc['TYPE'] == 'INT' or
                    $desc['TYPE'] == 'AMOUNT' or
                    $desc['TYPE'] == 'PCTG' or
                    $desc['TYPE'] == 'DATE' or
                    $desc['TYPE'] == 'GDATE' or
                    $desc['TYPE'] == 'GDAT' // or $desc['TYPE'] == 'TEXT' => strange it make all TEXT fields SEARCHABLE-SEPARATED
                )
                    or
                    $desc['TEXT-SEARCHABLE-SEPARATED']));
        // if($attribute=="academic_program_id") die("attribute $attribute is_searchable=$is_searchable, can_qsearch=$can_qsearch, is_qsearchable=$is_qsearchable, desc=".var_export($desc,true));
        $return = ($is_searchable and $is_qsearchable);

        return $return;
    }

    /**
     * @param AFWObject $object
     */
    public static final function isNotQSearchColReason(&$object, string $attribute, array $desc = [])
    {
        // $objme = AfwSession::getUserConnected();

        // @todo : this rule below is commented until review
        // this below rule should be reviewed because $object for Qsearch form is empty object and some attributes can be 
        // non applicable for empty object but any way we can search in database of filled objects
        // if (!$object->attributeIsApplicable($attribute)) return 'is not applicable';

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }
        list($is_searchable, $reason_ns) = AfwPrevilegeHelper::isSearchCol($object, $attribute, $desc, true);
        if (!$is_searchable) return 'is not searchable column : ' . $reason_ns;
        $can_qsearch =
            ($desc['QSEARCH'] or
                !isset($desc['QSEARCH']) and $desc['SEARCH-BY-ONE']);

        if (!$can_qsearch) return 'is not defined as quick searchable column';
        $is_qsearchable =
            (($desc['TYPE'] == 'PK' or
                $desc['TYPE'] == 'FK' or
                $desc['TYPE'] == 'ENUM' or
                $desc['TYPE'] == 'YN' or
                $desc['TYPE'] == 'INT' or
                $desc['TYPE'] == 'AMOUNT' or
                $desc['TYPE'] == 'PCTG' or
                $desc['TYPE'] == 'DATE' or
                $desc['TYPE'] == 'GDATE' or
                $desc['TYPE'] == 'GDAT' // or $desc['TYPE'] == 'TEXT' => strange it make all TEXT fields SEARCHABLE-SEPARATED
            )
                or
                $desc['TEXT-SEARCHABLE-SEPARATED']);
        if (!$is_qsearchable) return 'column type is not simple quick searchable & is not text-searchable separately';


        return 'no clear reason. Normally it should be qseach column (may be isNotQSearchColReason method has not been synched with isSearchCol method)';
    }


    /**
     * @param AFWObject $object
     */
    public static final function isSearchCol(&$object, string $attribute, array $desc = [], $returnReason = false)
    {
        $lang = AfwLanguageHelper::getGlobalLanguage();

        $objme = AfwSession::getUserConnected();

        $SEARCH_LANG = 'SEARCH-' . strtoupper($lang);

        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        $is_searchable =
            ($desc['TYPE'] == 'PK' or
                $desc['SEARCH'] or
                $desc['SEARCH-BY-ONE'] or
                $desc[$SEARCH_LANG] or
                $attribute == $object->fld_ACTIVE() and ($objme) and $objme->isAdmin());

        //@todo : rafik implemeter cas d'un shortcut et le parent du shortcut est un PART-JOIN
        //    "SHORTCUT-PART-JOIN" est un attribue temporaire n'as aucun sens sauf activer le QSearch pour un shortcut
        //    pour mes print screen pour ecriture des specifications
        $can_be_searched_technically =
            ($desc['CATEGORY'] == 'SEARCHABLE' or
                $desc['CATEGORY'] == '' or
                $desc['FIELD-FORMULA'] or
                $desc['SHORTCUT'] and $desc['SHORTCUT-PART-JOIN']);

        $attributeIsToDisplayForMe = $attributeIsToDisplayForAll = AfwPrevilegeHelper::keyIsToDisplayForUser(
            $object,
            $attribute,
            null
        );

        if (!$attributeIsToDisplayForMe) {
            $attributeIsToDisplayForMe = AfwPrevilegeHelper::keyIsToDisplayForUser(
                $object,
                $attribute,
                $objme
            );
        }




        $return =
            ($attributeIsToDisplayForMe and
                $can_be_searched_technically and
                $is_searchable);

        $reason = "";

        if (!$return and $returnReason) {
            $reason = $attributeIsToDisplayForMe ? "" : "column is not searchable because not showable";
            if (!$reason) $reason = $can_be_searched_technically ? "" : "column is not searchable because not CATEGORY SEARCHABLE neither CATEGORY empty neither has FIELD-FORMULA nor SHORTCUT-PART-JOIN nor SHORTCUT attributes";
            if (!$reason) $reason = $is_searchable ? "" : "column is not searchable because not PK has not SEARCH-BY-ONE nor SEARCH attributes and it is not admin searchable for admin autheticated user";
        }
        //die("$attribute : return=$return = $attributeIsToDisplayForMe and $can_be_searched_technically and $is_searchable ".var_export($desc,true));
        return $returnReason ? [$return, $reason] : $return;
    }


    /**
     * @param AFWObject $object
     */
    public static final function isToShowCol(&$object, string $attribute, array $desc = [])
    {
        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        return !isset($desc['SHOW']) and $desc['EDIT'] or $desc['SHOW'];
    }

    /**
     * @param AFWObject $object
     */
    public static final function getToShowCols(&$object)
    {
        $tableau = [];

        $all_FIELDS = $object->getAllAttributes();

        foreach ($all_FIELDS as $attribute) {
            if (self::isToShowCol($object, $attribute)) {
                $tableau[] = $attribute;
            }
        }
        return $tableau;
    }


    /**
     * @param AFWObject $object
     */
    public static final function isMiniBoxCol(&$object, string $attribute, array $desc = [])
    {
        if (!$desc) {
            $desc = AfwStructureHelper::getStructureOf($object, $attribute);
        } else {
            $desc = AfwStructureHelper::repareMyStructure($object, $desc, $attribute);
        }

        return (!isset($desc['MINIBOX']) and $desc['RETRIEVE'] and !$desc['MINIBOX-PREVENT']) or $desc['MINIBOX'];
    }

    /**
     * @param AFWObject $object
     */
    public static final function getMiniBoxCols(&$object, $only_applicable = true)
    {
        $tableau = [];

        $FIELDS_ALL = $object->getAllAttributes();

        foreach ($FIELDS_ALL as $attribute) {
            if (
                AfwPrevilegeHelper::isMiniBoxCol($object, $attribute) and
                ((!$only_applicable) or ($object->attributeIsApplicable($attribute)))
            ) {
                $tableau[] = $attribute;
            }
        }
        if (count($tableau) == 0) die("no MiniBoxCols => FIELDS_ALL = " . var_export($FIELDS_ALL, true));
        // if (self::$TABLE == "school") die(self::$TABLE . " => FIELDS_ALL = " . var_export($FIELDS_ALL, true));
        return $tableau;
    }
}
