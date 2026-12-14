<?php

class AfwDataUpdateHelper
{
    public static function mail_error_to_administrator($error)
    {
        return UfwBatch::emailError('nicpt_db_update', 'AUTOMATIC Update NIC-PT Database', $error);
    }

    public static function throw_error($error, $email_to_admin = false)
    {

        UfwBatch::print_error($error);
        if ($email_to_admin) {
            // @todo : mail_error_to_administrator($error);
        }

        die();
    }

    public static function setReadyAndCurrentCursorDate(
        string $dbserver,
        string $table_name,
        string $cursor_datetime,
        int $inserted,
        int $updated,
        int $ignored,
        int $errors,
        int $retreived,
        int $all_minutes_inc,
        string $db_name = ''
    ) {

        if (! $table_name) {
            throw new AfwRuntimeException('to execute setCurrentCursorDate table_name should be provided');
        }
        $now = date("Y-m-d H:i:s");
        

        

        

        if ($retreived > 2900) {
            $next_minutes_inc = round($all_minutes_inc * 2900 / $retreived);
            if ($next_minutes_inc < 1) $next_minutes_inc = 1;
        }
        elseif ($retreived < 500) {
            $zero_coef = 1.0 + 0.1*(500-$retreived)/500;
            if(($retreived < 200) and ($all_minutes_inc<720)) $zero_coef += 0.2*(720-$all_minutes_inc)/720;
            
            $nb_months_diff = AfwDateHelper::timeDiffInHours($now, $cursor_datetime)/(30*24);
            if($nb_months_diff>12) $nb_months_diff = 12;
            $diff_coef = 1.0 + 0.5*$nb_months_diff/12;
            $next_minutes_inc = round(1.2*$diff_coef*$zero_coef*$all_minutes_inc);
            if($next_minutes_inc>8640) $next_minutes_inc = 8640; // 6*24*60
            
        } 
        else $next_minutes_inc = $all_minutes_inc;

        $query_set_current_cursor_date = "update $db_name.table_update_log 
            set current_cursor_date = '$cursor_datetime', 
               `status` = 'R', 
               nb_records_inserted = nb_records_inserted + $inserted, 
               nb_records_updated = nb_records_updated + $updated, 
               nb_records_ignored = nb_records_ignored + $ignored,
               nb_errors = nb_errors + $errors,
               total_retreived = total_retreived + $retreived,
               nb_retreived = $retreived,
               nb_minutes = $all_minutes_inc,
               next_minutes_inc = $next_minutes_inc,
               nb_run = nb_run + 1,
               status_date = '$now'
               where table_name = '$table_name'";

        AfwDB::execQuery($dbserver, $query_set_current_cursor_date, "setReadyAndCurrentCursorDate for table_name=$table_name to cursor_date=$cursor_datetime and status=R");

        $query_insert_table_api_log = "insert into $db_name.table_api_log 
            set table_name = '$table_name',
               run_time = '$now', 
               current_cursor_date = '$cursor_datetime', 
               nb_minutes_done = $all_minutes_inc, 
               nb_records_retrieved = $retreived, 
               nb_minutes_next = $next_minutes_inc";

        AfwDB::execQuery($dbserver, $query_insert_table_api_log, "setReadyAndCurrentCursorDate/table_api_log for table_name=$table_name for cursor_date=$cursor_datetime and nb_minutes_done = $all_minutes_inc and nb_records_retrieved = $retreived, ");
    }

    public static function setCursorTableWorking(string $dbserver, string $table_name, string $db_name = '')
    {

        if (! $table_name) {
            throw new AfwRuntimeException('to execute setCurrentCursorDate table_name should be provided');
        }

        $now = date("Y-m-d H:i:s");
        $query_set_current_cursor_date = "update $db_name.table_update_log set `status` = 'W', status_date = '$now' where table_name = '$table_name'";

        AfwDB::execQuery($dbserver, $query_set_current_cursor_date, "setCursorTableWorking for table_name=$table_name to status=W");
    }

    public static function checkIfSomeJobRunning(string $dbserver, string $db_name = '')
    {
        $query_check_if_some_job_running = "select `status` from $db_name.table_update_log where `status` = 'W'";

        $result = AfwDB::getValueFromSQL($dbserver, $query_check_if_some_job_running, 'status');
        if ($result == 'W') {
            return true;
        } else {
            return false;
        }
    }

    public static function getCurrentCursorDate(string $dbserver, array $table_config, string $db_name = '')
    {

        $table_name             = $table_config['table_name'];
        if (! $table_name) {
            throw new AfwRuntimeException('to execute getCurrentCursorDate table_name should be provided see your table config : ' . var_export($table_config, true));
        }

        $query_get_current_cursor_date = "select * from $db_name.table_update_log where table_name = '$table_name'";

        $result = AfwDB::getRowFromSQL($dbserver, $query_get_current_cursor_date);
        if (! $result) {
            throw new AfwRuntimeException("getCurrentCursorDate : no record found in table_update_log for table_name=$table_name");
        }

        return [$result['current_cursor_date'], $result['status'], $result['status_date'], $result];
    }

    public static function get_last_timestamp(string $dbserver, array $table_config, string $forced_job_timestamp, string $default_timestamp)
    {
        $table_name             = $table_config['table_name'];
        $destination_timestamp_field = $table_config['destination_timestamp_field'];
        if (! $table_name) {
            throw new AfwRuntimeException('to execute get_last_timestamp table_name should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $destination_timestamp_field) {
            throw new AfwRuntimeException('to execute get_last_timestamp destination_timestamp_field should be provided see your table config : ' . var_export($table_config, true));
        }

        $query_get_last_timestamp = "select max($destination_timestamp_field) as dest_tstamp from $table_name where $destination_timestamp_field <= '$forced_job_timestamp'";

        $dest_tstamp = AfwDB::getValueFromSQL($dbserver, $query_get_last_timestamp, 'dest_tstamp');
        if (! $dest_tstamp) {
            $dest_tstamp = $default_timestamp;
        }

        return $dest_tstamp;
    }

    /**
     * @param string $dbserver
     * @param array $items
     * @param array $table_config
     * @param bool $simul
     * @param string $job_param_source_tstamp
     * 
     */
    public static function data_update($dbserver, $items, $table_config, $simul, $job_param_source_tstamp)
    {
        $table_name             = $table_config['table_name'];
        $source_api_timestamp_field = $table_config['source_api_timestamp_field'];
        $source_api_deleted_at_field = $table_config['source_api_deleted_at_field'];
        $destination_timestamp_field = $table_config['destination_timestamp_field'];

        $mapping_cols        = $table_config['mapping_cols'];
        if ((!$mapping_cols[$source_api_timestamp_field]) or ($mapping_cols[$source_api_timestamp_field] != $destination_timestamp_field)) {
            throw new AfwRuntimeException('to execute standard etl data_update mapping TSTMP source and destination should be provided correctly see your table config : ' . var_export($table_config, true));
        }
        $pkey_arr            = $table_config['pkey'];
        $rowVersionCol       = $table_config['rowVersionCol'];
        $lastOperationCol    = $table_config['lastOperationCol'];
        $lastOperationValues = $table_config['lastOperationValues'];
        $lastOperationInsert = $lastOperationValues['insert'];
        $lastOperationUpdate = $lastOperationValues['update'];
        $lastOperationDelete = $lastOperationValues['delete'];


        $data_api_id = $table_config['data_api_id'];
        $mapping_job_id = $table_config['mapping_job_id'];
        $executionLog = $table_config['executionLog'];
        $run_date = $table_config['run_date'];

        $apiExecObj = null;

        if ($executionLog) {
            if (!$mapping_job_id) throw new AfwRuntimeException("data_update : mapping_job_id is mandatory field in table_config when executionLog is true");
            if (!$data_api_id) throw new AfwRuntimeException("data_update : data_api_id is mandatory field in table_config when executionLog is true");

            AfwAutoLoader::addModule("etl");
            $apiExecObj = ApiExecution::loadByMainIndex($mapping_job_id, $data_api_id, $run_date);
        }


        if (! $table_name) {
            throw new AfwRuntimeException('to execute standard etl data_update table_name should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $source_api_timestamp_field) {
            throw new AfwRuntimeException('to execute standard etl data_update source_api_timestamp_field should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $destination_timestamp_field) {
            throw new AfwRuntimeException('to execute standard etl data_update destination_timestamp_field should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $mapping_cols) {
            throw new AfwRuntimeException('to execute standard etl data_update mapping_cols should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $pkey_arr) {
            throw new AfwRuntimeException('to execute standard etl data_update pkey should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $rowVersionCol) {
            throw new AfwRuntimeException('to execute standard etl data_update rowVersionCol should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $lastOperationCol) {
            throw new AfwRuntimeException('to execute standard etl data_update lastOperationCol should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $lastOperationValues) {
            throw new AfwRuntimeException('to execute standard etl data_update lastOperationValues should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $lastOperationInsert) {
            throw new AfwRuntimeException('to execute standard etl data_update lastOperationInsert should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $lastOperationUpdate) {
            throw new AfwRuntimeException('to execute standard etl data_update lastOperationUpdate should be provided see your table config : ' . var_export($table_config, true));
        }

        if (! $lastOperationDelete) {
            throw new AfwRuntimeException('to execute standard etl data_update lastOperationDelete should be provided see your table config : ' . var_export($table_config, true));
        }

        $pkey2_arr            = $table_config['pkey-2'];
        $reset2_offset        = $table_config['reset-2-offset'];
        $new_stamp            = $job_param_source_tstamp;
        $queries              = [];
        $inserted             = 0;
        $updated              = 0;
        $ignored              = 0;
        $errors               = [];
        $continueAndSendAlert = true;
        $items_count          = count($items);
        $item = null;
        foreach ($items as $ii => $item) {
            $pkey_cond = '1';
            $record_definition = '';
            foreach ($pkey_arr as $pkey_col) {
                $table_column = $mapping_cols[$pkey_col];
                //if ( strlen( $table_column )<10 ) $table_column = "not mapped [$pkey_col]";
                if (! $table_column) {
                    $table_column = "PK-COL-NOT-MAPPED[$pkey_col]";
                }

                //$pkey_cond .= " and $table_column = ".$item->$pkey_col.';';
                $pkey_cond .= " and $table_column = '" . $item->$pkey_col . "'";
                $record_definition .= "$pkey_col:" . $item->$pkey_col . "+";
            }
            $record_definition = trim($record_definition, '+');
            $record_json = json_encode($item);

            /*
            if ($pkey2_arr) {
                $reset_pk2  = '';
                $pkey2_cond = '1';
                foreach ($pkey2_arr as $pkey2_col) {
                    $table_column2 = $mapping_cols[$pkey2_col];
                    //if ( strlen( $table_column )<10 ) $table_column = "not mapped [$pkey_col]";
                    if (! $table_column2) {
                        $table_column2 = "[$pkey2_col]";
                    }

                    //$pkey_cond .= " and $table_column = ".$item->$pkey_col.';';
                    $pkey2_cond .= " and $table_column2 = '" . $item->$pkey2_col . "'";
                    $reset_pk2 .= ", $table_column2 = $table_column2 + $reset2_offset";

                }
                $pkey1_cond = $pkey_cond;
                $pkey_cond  = "(($pkey1_cond) or ($pkey2_cond))";
            }*/
            try {
                // find if this record already exists
                $query_timestamp_of_this_record = "select max($destination_timestamp_field) as dest_tstamp from $table_name \nwhere $pkey_cond";
                $not_recent_reason = "";
                $record_dest_tstamp = AfwDB::getValueFromSQL($dbserver, $query_timestamp_of_this_record, 'dest_tstamp');
                if (! $record_dest_tstamp) {
                    $found = false;
                    $recently_updated = false;
                } else {
                    $found = true;
                    if ($item->$source_api_timestamp_field > $record_dest_tstamp) {
                        $recently_updated = true;
                        if ($item->$source_api_timestamp_field > $new_stamp) {
                            $new_stamp = $item->$source_api_timestamp_field;
                        }
                    } else {
                        $not_recent_reason = "received record time stamp : " . $item->$source_api_timestamp_field . " vs existing record time stamp  " . $record_dest_tstamp;
                        $not_recent_reason .= "<br>It may be malfunction in the source giving the records duplicated or the defined Primay key defined in settings is not correct";
                        $recently_updated = false;
                    }
                }



                $queries[] = ['title' => 'find if this record already exists', 'sql' => $query_timestamp_of_this_record, 'type' => 'info'];

                if ($found) {
                    UfwBatch::print_info("record found : $pkey_cond");
                    if ($recently_updated) {
                        // update record
                        $set_sentence = '';
                        foreach ($mapping_cols as $json_column => $table_column) {
                            if (AfwStringHelper::stringContain($json_column, '(')) {
                                // it means formula
                                if ($set_sentence) {
                                    $set_sentence .= ', ';
                                }

                                $set_sentence .= "$table_column = " . $json_column;
                            } else {
                                if (! isset($item->$json_column)) {
                                }

                                if (! in_array($json_column, $pkey_arr)) {
                                    if ($set_sentence) {
                                        $set_sentence .= ', ';
                                    }

                                    $set_sentence .= "$table_column = '" . addslashes($item->$json_column) . "'";
                                }
                            }
                        }
                        $jj = $ii + 1;
                        /*
                        if ( $pkey2_arr )
                        {
                            // This code because when we have 2 unique keys in a table if one of them change it may cause duplicate error and the record
                            $title = "delete logically any changed PK values before update record $jj/$items_count";
                            UfwBatch::print_info( $title );
                            $query_log_del_record = "update $table_name set $rowVersionCol=$rowVersionCol+1, $lastOperationCol='$lastOperationDelete' $reset_pk2 \nwhere $pkey_cond";
                            if ( !$simul ) AfwDB::execQuery( $dbserver, $query_log_del_record, $title, $continueAndSendAlert );
                            $queries[] = array( 'title'=>$title, 'sql'=>$query_log_del_record, 'type'=>'warning' );
                        }
                        */

                        $title = "update record $jj/$items_count";
                        if ($item->$source_api_deleted_at_field) {
                            $lastOperationHere = $lastOperationDelete;
                            $status = 'delete';
                        } else {
                            $lastOperationHere = $lastOperationUpdate;
                            $status = 'update';
                        }
                        UfwBatch::print_info($title);
                        $query_update_record = "update $table_name set $set_sentence, $rowVersionCol=$rowVersionCol+1, $lastOperationCol='$lastOperationHere' \nwhere $pkey_cond";
                        if (! $simul) {
                            AfwDB::execQuery($dbserver, $query_update_record, $title, $continueAndSendAlert);
                        }

                        $queries[] = ['title' => $title, 'sql' => $query_update_record, 'type' => 'warning'];
                        $updated++;
                        $log_title = $title;
                        $log_details = $query_update_record;
                        if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                            RecordLog::loadByMainIndex(
                                $apiExecObj->id,
                                $ii + 1,
                                $item->page,
                                $status,
                                $record_definition,
                                $record_json,
                                $log_title,
                                $log_details,
                                true
                            );
                        } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                    } else {
                        UfwBatch::print_warning("record will be ignored reason : $not_recent_reason");
                        $ignored_record = '';
                        foreach ($mapping_cols as $json_column => $table_column) {
                            if ($ignored_record) {
                                $ignored_record .= ', ';
                            }

                            $ignored_record .= "$table_column : " . $item->$json_column;
                        }
                        $title     = 'ignore record';
                        $queries[] = ['title' => "$title", 'sql' => "-- $table_name record ignored : $ignored_record :: API record tmstamp=" . $item->$source_api_timestamp_field . ' vs DB record tmstmp : ' . $record_dest_tstamp . ", job_param_timestamp = $job_param_source_tstamp", 'type' => 'error'];
                        $ignored++;
                        $log_title = $title;
                        $log_details = $not_recent_reason;
                        if ($mapping_job_id && $data_api_id && $executionLog and $apiExecObj) {
                            RecordLog::loadByMainIndex(
                                $apiExecObj->id,
                                $ii + 1,
                                $item->page,
                                'ignore',
                                $record_definition,
                                $record_json,
                                $log_title,
                                $log_details,
                                true
                            );
                        } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                    }
                } else {
                    // insert record
                    $set_sentence = '';
                    $title        = 'insert record';
                    $reason = "";

                    foreach ($mapping_cols as $json_column => $table_column) {
                        if (AfwStringHelper::stringContain($json_column, '(')) {
                            // it means formula
                            if ($set_sentence) {
                                $set_sentence .= ', ';
                            }

                            $set_sentence .= "$table_column = " . $json_column;
                        } else {
                            if (($table_column == 'STUDENT_ID') and (strlen($item->$json_column) <= 3)) {
                                $ignored_record = '';
                                foreach ($mapping_cols as $json_column => $table_column) {
                                    if ($ignored_record) {
                                        $ignored_record .= ', ';
                                    }

                                    $ignored_record .= "$table_column : " . $item->$json_column;
                                }
                                $title     = 'ignore record';
                                $reason = "because IDN of student is bad";
                                $queries[] = ['title' => "$title", 'sql' => "-- $table_name record ignored : $ignored_record $reason", 'type' => 'error'];
                                $ignored++;
                                $log_title = $title;
                                $log_details = $reason;
                                if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                                    RecordLog::loadByMainIndex(
                                        $apiExecObj->id,
                                        $ii + 1,
                                        $item->page,
                                        'ignore',
                                        $record_definition,
                                        $record_json,
                                        $log_title,
                                        $log_details,
                                        true
                                    );
                                } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                            } else {
                                if ($set_sentence) {
                                    $set_sentence .= ', ';
                                }
                                $json_column_value_escaped = ((string) $item->$json_column);
                                $json_column_value_escaped = str_replace("'", "''", $json_column_value_escaped);
                                $set_sentence .= "$table_column = '$json_column_value_escaped'";
                            }
                        }
                    }
                    if ($title == 'insert record') {
                        if ($item->$source_api_deleted_at_field) {
                            $lastOperationHere = $lastOperationDelete;
                            $status = 'delete';
                        } else {
                            $lastOperationHere = $lastOperationInsert;
                            $status = 'insert';
                        }
                        $query_insert_record = "insert into $table_name set $set_sentence, $rowVersionCol=1, $lastOperationCol='$lastOperationHere'";
                        if (! $simul) {
                            AfwDB::execQuery($dbserver, $query_insert_record, $title, $continueAndSendAlert);
                        }

                        $queries[] = ['title' => $title, 'sql' => $query_insert_record, 'type' => 'sql'];
                        $inserted++;
                        $log_title = $title;
                        $log_details = $query_insert_record;
                        if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                            RecordLog::loadByMainIndex(
                                $apiExecObj->id,
                                $ii + 1,
                                $item->page,
                                $status,
                                $record_definition,
                                $record_json,
                                $log_title,
                                $log_details,
                                true
                            );
                        } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                    } else {
                        $log_title = "Update ignored";
                        $log_details = $reason;
                        if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                            RecordLog::loadByMainIndex(
                                $apiExecObj->id,
                                $ii + 1,
                                $item->page,
                                'ignore',
                                $record_definition,
                                $record_json,
                                $log_title,
                                $log_details,
                                true
                            );
                        } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                    }
                }
            } catch (Exception $e) {
                $log_title = "Update failed with thrown Exception";
                $log_details = $e->getMessage();
                if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                    RecordLog::loadByMainIndex(
                        $apiExecObj->id,
                        $ii + 1,
                        $item->page,
                        'error',
                        $record_definition,
                        $record_json,
                        $log_title,
                        $log_details,
                        true
                    );
                } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                $ignored++;
                $error_title = $log_title . " : " . $log_details;
                UfwBatch::print_error($error_title);
                $errors[] = $error_title;
            } catch (Error $e) {
                $log_title = "Update failed with thrown Error";
                $log_details = $e->getMessage();
                if ($mapping_job_id && $data_api_id && $executionLog && $apiExecObj) {
                    RecordLog::loadByMainIndex(
                        $apiExecObj->id,
                        $ii + 1,
                        $item->page,
                        'error',
                        $record_definition,
                        $record_json,
                        $log_title,
                        $log_details,
                        true
                    );
                } else UfwBatch::print_warning("ETL executionLog disabled : case $log_title : mapping_job_id=$mapping_job_id && data_api_id=$data_api_id && executionLog=$executionLog");
                $ignored++;
                $error_title = $log_title . " : " . $log_details;
                UfwBatch::print_error($error_title);
                $errors[] = $error_title;
            }
        }

        return [$inserted, $updated, $ignored, $queries, $new_stamp, $errors];
    }


    private static function paginate($items_arr, $page_number)
    {
        foreach ($items_arr as $indx => $an_item) {
            $items_arr[$indx]->page = $page_number;
        }

        return $items_arr;
    }

    public static function consume_api($apiConfig, $url, $data = null, $recursive = true, $max_tentatives = 20, $print_debugg = true, $force_mode = false, $lang = 'ar', $throwError = true, $sleep_time_in_seconds = 10)
    {
        $warning = "";
        $itemsAttribute = $apiConfig['items-attribute'];
        if (! $itemsAttribute) {
            throw new AfwRuntimeException('items-attribute missed in the apiConfig array : ' . var_export($apiConfig, true));
        }

        $inputPageAttribute = $apiConfig['input-page-attribute'];
        if ($recursive and ! $inputPageAttribute) {
            throw new AfwRuntimeException('in recursive mode we need the page-attribute to be configured in the apiConfig array : ' . var_export($apiConfig, true));
        }

        $data_api_id = $apiConfig['data_api_id'];
        $mapping_job_id = $apiConfig['mapping_job_id'];
        $executionLog = $apiConfig['executionLog'];
        $run_date = $apiConfig['run_date'];

        $apiExecObj = null;

        if ($executionLog) {
            if (!$mapping_job_id) throw new AfwRuntimeException("consume_api : mapping_job_id is mandatory field in apiConfig when executionLog is true");
            if (!$data_api_id) throw new AfwRuntimeException("consume_api : data_api_id is mandatory field in apiConfig when executionLog is true");

            AfwAutoLoader::addModule("etl");

            $apiExecObj = ApiExecution::loadByMainIndex($mapping_job_id, $data_api_id, $run_date, json_encode($data), "see log details ...", "see log details ...", true);
        }


        $apiConfigObject = new AfwConfigObject($apiConfig, $data);
        $metaAttribute   = $apiConfig['meta-attribute'];
        if (! $metaAttribute) {
            throw new AfwRuntimeException('meta-attribute name missed in the apiConfig array : ' . var_export($apiConfig, true));
        }

        $pageCountAttribute = $apiConfig['page-count-attribute'];
        if (! $pageCountAttribute) {
            throw new AfwRuntimeException('page-count-attribute name (to find in meta array) missed in the apiConfig array : ' . var_export($apiConfig, true));
        }

        $currentPageAttribute = $apiConfig['current-page-attribute'];
        if (! $currentPageAttribute) {
            throw new AfwRuntimeException('we need the current-page-attribute name (to find in meta array) to be configured in the apiConfig array : ' . var_export($apiConfig, true));
        }

        $max_pages = $apiConfig['max-pages'];
        if (! $max_pages) {
            $max_pages = 60000;
        }

        if (! $data) {
            $data = [];
        }

        if ($max_tentatives < 1) {
            $max_tentatives = 1;
        }

        $result = null;

        $tentative = 1;
        while ($tentative <= $max_tentatives) {
            if ($inputPageAttribute) $apiConfigObject->setData($inputPageAttribute, 1);
            $result = AfwApiConsumeHelper::runAPI($url, $apiConfigObject, 'data', $lang);

            if ($result['success'] and isset($result['result']->$itemsAttribute)) {
                $title_o = "TEN $tentative/$max_tentatives URL=" . $result['url'] . ' COUNT=' . count($result['result']->$itemsAttribute);
                if ($print_debugg) {
                    UfwBatch::print_debugg($title_o);
                }

                if ($mapping_job_id && $data_api_id && $executionLog) {
                    ExecutionLog::loadByMainIndex(
                        $apiExecObj->id,
                        1,
                        json_encode($apiConfigObject->getAllData()),
                        $result['response'],
                        $title_o,
                        true
                    );
                }


                $tentative = $max_tentatives + 1;
            } else {
                if ($print_debugg) {
                    UfwBatch::print_debugg("FAIL WARNING : FIRST PAGE, TEN $tentative/$max_tentatives failed with response : " . $result['response']);
                }
                sleep($sleep_time_in_seconds);
                $sleep_time_in_seconds += 5;
            }

            $tentative++;
        }

        $ok = $result['success'];

        if (!$result['success']) {
            $title_o = "After $max_tentatives tentatives the url : " . $result['url'] . ' failed';
            $error_msg = "$title_o and got response : " . $result['response'];
            if ($mapping_job_id && $data_api_id && $executionLog) {
                ExecutionLog::loadByMainIndex(
                    $apiExecObj->id,
                    1,
                    json_encode($apiConfigObject->getAllData()),
                    $result['response'],
                    $title_o,
                    true
                );
            }
            UfwBatch::print_error($error_msg);
            if ($throwError) {
                throw new AfwRuntimeException($error_msg);
            } else {
                $ok = false;
            }
        }



        $items = [];

        if ($ok) {
            $currentPage = $result['result']->$metaAttribute->$currentPageAttribute;
            $page        = $currentPage;
            $items     = self::paginate($result['result']->$itemsAttribute, $page);
            $pageTotal = $pageCount = $result['result']->$metaAttribute->$pageCountAttribute;




            if ($recursive) {

                if ($pageCount > $currentPage + $max_pages - 1) {
                    if ($force_mode == "do-max-pages") {
                        $oldPageCount = $pageCount;
                        $pageCount = $currentPage + $max_pages - 1;
                        $warning = "page count was $oldPageCount and become $pageCount = $currentPage >> $max_pages pages ";
                    } else {
                        throw new AfwRuntimeException("too much pages ($pageCount) max of page $max_pages please use force mode (to-implement)");
                    }
                }

                $result_2 = null;

                for ($page = $currentPage + 1; $page <= $pageCount; $page++) {
                    $apiConfigObject->setData($inputPageAttribute, $page);
                    $tentative = 1;
                    while ($tentative <= $max_tentatives) {
                        $result_2 = AfwApiConsumeHelper::runAPI($url, $apiConfigObject, 'data', $lang);

                        if ($result_2['success'] and isset($result_2['result']->$itemsAttribute)) {
                            $title_o = "PAGE$page/$pageCount TEN$tentative URL=" . $result_2['url'] . ' COUNT=' . count($result_2['result']->$itemsAttribute);
                            if ($print_debugg) {
                                UfwBatch::print_debugg($title_o);
                            }

                            if ($mapping_job_id && $data_api_id && $executionLog) {
                                ExecutionLog::loadByMainIndex(
                                    $apiExecObj->id,
                                    $page,
                                    json_encode($apiConfigObject->getAllData()),
                                    $result_2['response'],
                                    $title_o,
                                    true
                                );
                            }

                            $items_2 = self::paginate($result_2['result']->$itemsAttribute, $page);
                            // die( var_export( $result_2, true ) );
                            // echo 'merging \n';
                            if (! is_array($items)) {
                                $items = [];
                            }

                            // $before = count( $items );
                            if (! is_array($items_2)) {
                                $items_2 = [];
                            }

                            // $new = count( $items_2 );
                            $items = array_merge($items, $items_2);
                            $after = count($items);
                            if ($print_debugg) {
                                UfwBatch::print_debugg("$title_o after merge : $after record(s)");
                            }

                            $tentative = $max_tentatives;
                        } else {
                            if ($print_debugg) {
                                UfwBatch::print_debugg("FAIL WARNING : PAGE $page, TEN $tentative/$max_tentatives failed with response : " . $result_2['response']);
                            }
                            sleep($sleep_time_in_seconds);
                        }

                        $tentative++;
                    }

                    if (! $result_2['success']) {
                        $title_o = "Processing page $page/$pageCount After $max_tentatives tentatives the url : " . $result_2['url'] . ' failed';
                        $error_msg = "$title_o and got response : " . $result_2['response'];
                        if ($mapping_job_id && $data_api_id && $executionLog) {
                            ExecutionLog::loadByMainIndex(
                                $apiExecObj->id,
                                $page,
                                json_encode($apiConfigObject->getAllData()),
                                $result_2['response'],
                                $title_o,
                                true
                            );
                        }
                        UfwBatch::print_error($error_msg);
                        if ($throwError) {
                            throw new AfwRuntimeException($error_msg);
                        } else {
                            $ok = false;
                        }

                        break;
                    }

                    //echo "merged : $before+$new = $after\n";
                }
            }
        }

        if ($items and is_array($items)) $items_count = count($items);
        else $items_count = 0;

        if ($executionLog) {
            $apiExecObj->set("output", "REACHED=$page, TOTAL=$pageTotal, LOADED=$pageCount, RECORDS=$items_count, $warning");
            $apiExecObj->commit();
        }

        return ['ok' => $ok, 'current_page' => $page, 'last_page' => $pageCount, 'items' => $items];
    }
}
