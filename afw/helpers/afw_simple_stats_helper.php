<?php

class AfwSimpleStatsHelper
{
    private static string $html = "";
    public static function genereSimpleStatsHtml(string $module_server, string $query, $header_trad = []) : string
    {
        $data = AfwDatabase::db_recup_rows($query, $throw_error = true, $throw_analysis_crash = true, $module_server);
        list($html, $ids) = AfwShowHelper::tableToHtml($data, $header_trad);

        return $html;
    }


    public static function genereCrossStatsHtml(
        string $module_server,
        string $query,
        string $stats_code,
        array $stats_config,
        $header_trad = [],
        $decodeArr = [],
        $answerTableArr = [],
        $arrColorOf = []
    ) {
        $lang = AfwLanguageHelper::getGlobalLanguage();
        $statsData = AfwDatabase::db_recup_rows($query, $throw_error = true, $throw_analysis_crash = true, $module_server);
        $config_stats_display_cols = $stats_config['DISPLAY_COLS'];
        // $group_cols_arr = [];
        $config_group_cols      = $stats_config['GROUP_COLS'];
        $config_cross_stats_cols      = $stats_config['CROSS_STATS_COLS'];

        /*
        foreach ($config_group_cols as $group_col_index => $group_col_item) {
            $group_cols_arr[] = $group_col_item['COLUMN'];
        }
        */
        
        /*
        $arr = array(
            'statsData' => $statsData,
            'config_stats_display_cols' => $config_stats_display_cols,
            'config_cross_stats_cols' => $config_cross_stats_cols,
            'config_group_cols' => $config_group_cols,
            'header_trad' => $header_trad,
            'decodeArr' => $decodeArr,
            'answerTableArr' => $answerTableArr,
            'arrColorOf' => $arrColorOf,
            'lang' => $lang
        );

        $debugg_log = "rafik dbg genereCrossStatsHtml : will run statsDataToStatsCrossArrays with : <br>\n" . AfwExportHelper::afwExport($arr);
        */

        list($stat_trad, $stats_data_arr, $stats_big_header, $footer_sum_title_arr, $footer_total_arr, $bloc_col_end, $url_to_show_arr) = self::statsDataToStatsCrossArrays($statsData, $config_stats_display_cols, $config_cross_stats_cols, $config_group_cols, $header_trad, $decodeArr, $answerTableArr, $arrColorOf, $lang);
        /*
        $arrReturned = array(
            'stat_trad' => $stat_trad,
            'stats_data_arr' => $stats_data_arr,
            'stats_big_header' => $stats_big_header,
            'footer_sum_title_arr' => $footer_sum_title_arr,
            'footer_total_arr' => $footer_total_arr,
            'bloc_col_end' => $bloc_col_end,
            'url_to_show_arr' => $url_to_show_arr,
        );

        $debugg_log .= "<br>\n <b>has returned</b> : <br>\n" . AfwExportHelper::afwExport($arrReturned);

        return $debugg_log;*/

        return self::outputModeStatsTable($stats_config, $stat_trad, $stats_big_header, $stats_data_arr, $stats_code, $footer_sum_title_arr, $footer_total_arr, $bloc_col_end, $url_to_show_arr, $lang);
    }


    /**
     * @param array $decodeArr
     * @param array $list_cols : list of columns to show in group by with their display format (val, decode or show)
     * @param array $row : the row data
     * @param string $lang : the language to use for display

     */
    private static function prepareShowRow($decodeArr, $list_cols, $row, $lang)
    {
        $group_col_show_arr = [];
        foreach ($list_cols as $col_index => $group_col_item) {
            $group_col          = $group_col_item['COLUMN'];
            $col_display_format = $group_col_item['DISPLAY-FORMAT'];
            if ($col_display_format == 'show') {
                $col_display_format = 'decode';
            }

            $col_val = $row[$group_col];
            if ($col_display_format == 'val') {
                $group_col_display = $col_val;
            } elseif ($col_display_format == 'decode') {
                $group_col_display = $decodeArr[$group_col][$col_val];
            }

            $group_col_show_arr[$group_col]            = $group_col_display;
            $group_col_show_arr[$group_col . '_value'] = $col_val;
        }

        return $group_col_show_arr;
    }


    /**
     * @param array $statsData : the data to prepare for stats display, each row should contain at least the columns specified in config_group_cols and config_cross_stats_cols
     * @param array $config_stats_display_cols : configuration of columns to display in stats with their options like row sum, footer sum, show unit, url to show, etc.. this is used to prepare data for display and also to prepare footer total if needed
     * @param array $config_cross_stats_cols : configuration of columns to use for cross stats with their options like big column, filter column, etc.. this is used to prepare data for display and also to prepare big header if needed
     * @param array $config_group_cols : configuration of columns to use for grouping
     * @param array $stat_trad
     * @param array $decodeArr
     * @param array $answerTableArr
     * @param array $arrColorOf
     * @param string $lang : the language to use for display
     */

    public static function statsDataToStatsCrossArrays(
        $statsData,
        $config_stats_display_cols,
        $config_cross_stats_cols,
        $config_group_cols,
        $stat_trad,
        $decodeArr,
        $answerTableArr,
        $arrColorOf,
        $lang = "ar"
    ) {
        $stats_data_arr         = [];
        $footer_total_arr       = [];
        $footer_sum_title_arr   = [];
        $stats_big_header       = [];




        $big_col_key = $config_cross_stats_cols["bigcol"];
        $big_col_is_formula = $config_cross_stats_cols["bigcolisformula"];
        $col_key = $config_cross_stats_cols["col"];
        $filtercol = $config_cross_stats_cols["filtercol"];
        $row_key = $config_cross_stats_cols["row"];
        $val_key = $config_cross_stats_cols["val"];
        $big_color = $config_cross_stats_cols["big_color"];
        if (!$big_color) $big_color = 'blue';

        $footer_sum = $config_stats_display_cols[$val_key]['ROW_SUM'];
        if (!$footer_sum) $footer_sum = $config_stats_display_cols[$val_key]['FOOTER_SUM'];

        $col_sum = $config_stats_display_cols[$val_key]['COL_SUM'];

        if (!$stat_trad[$row_key]) $stat_trad[$row_key] = $row_key;
        if (!$stat_trad["cross_total"]) $stat_trad["cross_total"] = "الإجمالي";
        $stats_big_header[] = ['col_span' => 2, 'title' => '', 'color' => $big_color];
        $footer_sum_title_arr[$row_key]            = $stat_trad["cross_total"];


        $big_category = 0;
        $big_category_display = '';
        $big_category_col_span = 0;
        $big_obj_color = '';

        $objColList = $answerTableArr[$col_key];
        if (!$objColList) throw new AfwRuntimeException("statsDataToStatsCrossArrays : no answer-table defined for $col_key in answerTableArr");
        /**
         * @var AFWObject $objColItem
         */
        foreach ($objColList as $objColItemId => $objColItem) {
            if (is_object($objColItem) and $objColItem->id and $objColItem->getShortDisplay($lang)) {
                $cross_col = "cross_col_" . $objColItemId;
                $stat_trad[$cross_col] = $objColItem->getShortDisplay($lang);
                $bigDisplay = null;
                $bigValue = null;
                if ($big_col_key) {
                    $bigDisplay = $objColItem->decode($big_col_key, '', false, $lang);
                    $bigValue = $big_col_is_formula ? $objColItem->calc($big_col_key) : $objColItem->getVal($big_col_key);
                }
                if ($bigDisplay and $bigValue) {
                    if (($bigValue != $big_category)) {
                        if ($big_category and $big_category_display) { // previous group exists close it and create new

                            $stats_big_header[] = ['col_span' => $big_category_col_span, 'title' => $big_category_display, 'color' => $big_obj_color];
                            $big_category_col_span = 0;
                        }
                        $big_obj_color = $arrColorOf[$big_col_key][$bigValue];
                        if (!$big_obj_color) $big_obj_color = "black";
                        $big_category_display = $bigDisplay;
                        $big_category = $bigValue;
                    }
                    $big_category_col_span++;
                }
            }
            elseif(is_string($objColItem)) {
                $cross_col = "cross_col_" . $objColItemId;
                $stat_trad[$cross_col] = $objColItem;
            }
        }

        if ($big_category_col_span and $big_category_display) {
            $stats_big_header[] = ['col_span' => $big_category_col_span, 'title' => $big_category_display, 'color' => $big_obj_color];
        }





        $bloc_col_end    = [];
        $url_to_show_arr = [];


        foreach ($statsData as $stats_curr_row => $statsRow) {
            $group_col_show_arr = self::prepareShowRow($decodeArr, $config_group_cols, $statsRow, $lang);
            // $inputArr = array('decodeArr' => $decodeArr, 'config_group_cols' => $config_group_cols, 'statsRow' => $statsRow, 'lang' => $lang);
            // die("rafik dbg self::prepareShowRow of :".AfwExportHelper::afwExport($inputArr)." \n<br> returned ".AfwExportHelper::afwExport($group_col_show_arr));
            $row_id = $group_col_show_arr[$row_key . "_value"];
            $col_id = $group_col_show_arr[$col_key . "_value"];
            if (!$stats_data_arr[$row_id]) {
                $stats_data_arr[$row_id] = array();
                $stats_data_arr[$row_id][$row_key] = $group_col_show_arr[$row_key];
            }

            // die("row_id = $row_id = group_col_show_arr[${row_key}_value] col_id = $col_id = group_col_show_arr[${col_key}_value] objColList=" . var_export($objColList, true));


            reset($objColList);
            foreach ($objColList as $objColItemId => $objColItem) {
                if (is_object($objColItem) and $objColItem->id and $objColItem->getShortDisplay($lang)) {
                    $objColItemDisplay = $objColItem->getShortDisplay($lang);
                }
                elseif(is_string($objColItem)) {
                    $objColItemDisplay = $objColItem;
                }
                if (($col_id == $objColItemId) and $objColItemDisplay) {
                    $cross_col = "cross_col_" . $objColItemId;
                    $stats_value = $stats_data_arr[$row_id][$cross_col] = $statsRow[$val_key] ? $statsRow[$val_key] : 0;
                    // die("col_key=$col_key row_key=$row_key val_key=$val_key stats_data_arr[$row_id][$cross_col] = statsRow[$val_key] = $stats_value statsRow=" . var_export($statsRow, true) . "<br> stats_data_arr=" . var_export($stats_data_arr, true));
                    if ($footer_sum) {

                        if (! $footer_total_arr["cross_total"]) {
                            $footer_total_arr["cross_total"] = 0;
                        }
                        if (! $footer_total_arr[$cross_col]) {
                            $footer_total_arr[$cross_col] = 0;
                        }
                        $footer_total_arr[$cross_col] += $stats_value;
                        $footer_total_arr["cross_total"] += $stats_value;
                        // $footer_total_arr[ 'log'.$show_name ] .= '+'.$stats_data_arr[ $stats_curr_row ][ $show_name ];
                    }

                    if ($col_sum) {
                        if (!$stats_data_arr[$row_id]["cross_total"]) {
                            $stats_data_arr[$row_id]["cross_total"] = 0;
                        }
                        $stats_data_arr[$row_id]["cross_total"] += $stats_value;
                    }
                }
                // else die("rafik dbg 20261215 ($col_id != $objColItemId) or !objColItemDisplay = $objColItemDisplay  objColList=" . var_export($objColList, true));
            }
        }

        // die("statsData=" . var_export($statsData, true) . "<br> group_col_show_arr=" . var_export($group_col_show_arr, true) . "<br> stats_data_arr=" . var_export($stats_data_arr, true));


        return [$stat_trad, $stats_data_arr, $stats_big_header, $footer_sum_title_arr, $footer_total_arr, $bloc_col_end, $url_to_show_arr];
    }


    private static function addOutput(string $new_html)
    {
        self::$html .= $new_html . "\n";
    }

    private static function renderOutput()
    {
        $self_html = self::$html;
        self::$html = "";
        return $self_html;
    }

    /**
     * @param array $stats_config
     * @param array $stat_trad
     * @param array $stats_big_header
     * @param array $stats_data_arr
     * @param string $stats_code
     * @param array $footer_sum_title_arr
     * @param array $footer_total_arr
     * 
     *  
     */

    public static function outputModeStatsTable(
        $stats_config,
        $stat_trad,
        $stats_big_header,
        $stats_data_arr,
        $stats_code,
        $footer_sum_title_arr,
        $footer_total_arr,
        $bloc_col_end = [],
        $url_to_show_arr = [],
        $lang = "ar"
    ) {
        self::addOutput("<br><table class='display dataTable stats_table' cellspacing='3' cellpadding='4'>");

        // STEP 1.0 super header
        $config_stats_super_header = $stats_config['SUPER_HEADER'];
        $class_xqe_col = "x";
        if ($config_stats_super_header) {
            self::addOutput("   <tr>");
            foreach ($config_stats_super_header as $config_stats_super_header_col) {
                $config_stats_super_header_col_colspan = $config_stats_super_header_col["colspan"];
                $config_stats_super_header_col_title   = $stat_trad[$config_stats_super_header_col["title"]];

                self::addOutput("      <th colspan='$config_stats_super_header_col_colspan' class='xqe_hf_$class_xqe_col xqe_super_header'>$config_stats_super_header_col_title</th>");
                if ($class_xqe_col == "x") {
                    $class_xqe_col = "z";
                } else {
                    $class_xqe_col = "x";
                }
            }
            self::addOutput("   </tr>");
        }

        self::addOutput("<thead>");
        // STEP 2.0 big header
        if ($stats_big_header) {
            self::addOutput("   <tr>");
            foreach ($stats_big_header as $stats_big_header_group) {
                $col_span = $stats_big_header_group['col_span'];
                $title = $stats_big_header_group['title'];
                $color = $stats_big_header_group['color'];
                self::addOutput("      <th colspan='$col_span' class='xqe_hf_$class_xqe_col big_header stats_$color'>$title</th>");
                if ($class_xqe_col == "x") {
                    $class_xqe_col = "z";
                } else {
                    $class_xqe_col = "x";
                }
            }
            self::addOutput("   </tr>");
        }


        // STEP 3.0  The columns header
        $aligntd       = "center";
        $class_xqe_col = "x";
        $thead_html    = "";
        $thead_html .= "<tr>";
        foreach ($stat_trad as $col => $info) {
            if ($class_xqe_col == "x") {
                $class_xqe_col = "z";
            } else {
                $class_xqe_col = "x";
            }

            if ($bloc_col_end[$col]) {
                $bloc_col_end_class = "xqe_bloc_col_separator";
            } else {
                $bloc_col_end_class = "";
            }

            $col_categ = AfwShowHelper::statsColCategory($col);

            if ($class_xqe_col) {
                $class_xqe      = "xqe_hf_${class_xqe_col}";
                $class_xqe_prop = "class='$class_xqe $bloc_col_end_class stats_$col categ_$col_categ'";
            } else {
                $class_xqe_prop = "$bloc_col_end_class stats_$col categ_$col_categ";
            }

            $thead_html .= "      <th $class_xqe_prop align='$aligntd'><div class='stats-header'>$info</div></th>";
        }

        $thead_html .= "   </tr>";

        self::addOutput($thead_html);
        self::addOutput("</thead>");


        // STEP 4.0 Data
        $repeat_titles_nb_rows = $stats_config['REPEAT_TITLES_NB_ROWS'];
        if (!$repeat_titles_nb_rows) $repeat_titles_nb_rows = 20;
        $odd_even                    = "odd";
        $nb_rows_before_repeat_thead = 0;
        // die('RAFIK DEBUGG STATS 16/09/25 stats_data_arr = '.var_export($stats_data_arr, true));
        foreach ($stats_data_arr as $stats_curr_row => $stats_data_item) {
            if ($nb_rows_before_repeat_thead > $repeat_titles_nb_rows) {
                $nb_rows_before_repeat_thead = 0;
                self::addOutput($thead_html);
            }
            $class_xqe_col = "x";
            self::addOutput("   <tr>");
            foreach ($stat_trad as $col => $info) {
                $val_stat           = $stats_data_item[$col];
                $url_to_show_before = $url_to_show_arr[$col];
                $url_to_show        = AfwHtmlHelper::decodeHzmTemplate($url_to_show_before, $stats_data_item, $lang);
                /* if ($url_to_show_before and $url_to_show) {
            die("url_to_show_before=$url_to_show_before and url_to_show=$url_to_show decodeHzmTemplate from stats_data_item=" . var_export($stats_data_item, true));
        }*/

                if ($url_to_show) {
                    $val_stat_show = "<a class='stats-cell' target='_stats_details' href='$url_to_show'>" . $val_stat . "</a>";
                } else {
                    $val_stat_show = $val_stat;
                }

                if ($class_xqe_col == "x") {
                    $class_xqe_col = "z";
                } else {
                    $class_xqe_col = "x";
                }

                if ($bloc_col_end[$col]) {
                    $bloc_col_end_class = "xqe_bloc_col_separator";
                } else {
                    $bloc_col_end_class = "";
                }

                $col_categ = AfwShowHelper::statsColCategory($col);

                if ($class_xqe_col) {
                    $class_xqe      = "xqe_${odd_even}_${class_xqe_col}";
                    $class_xqe_prop = "class='stats-td $class_xqe $bloc_col_end_class stats_$col categ_$col_categ'";
                } else {
                    $class_xqe_prop = "class='stats-td $bloc_col_end_class stats_$col categ_$col_categ'";
                }

                self::addOutput("      <td $class_xqe_prop align = '$aligntd'><div class='stats-header'>$val_stat_show</div></td>");
            }
            self::addOutput("   </tr>");
            if ($odd_even == "odd") {
                $odd_even = "even";
            } else {
                $odd_even = "odd";
            }

            $nb_rows_before_repeat_thead++;
        }

        $class_xqe_col = "x";

        self::addOutput("<tfoot>");
        $global_footer_sum     = $stats_config['FOOTER_SUM'];
        if (!$global_footer_sum)    $global_footer_sum = $stats_config['ROW_SUM'];
        if ($global_footer_sum) {
            self::addOutput("\n<tr>");
            foreach ($stat_trad as $col => $info) {
                if ($class_xqe_col == "x") {
                    $class_xqe_col = "z";
                } else {
                    $class_xqe_col = "x";
                }

                if ($footer_sum_title_arr[$col]) {
                    $footer_total_val = $footer_sum_title_arr[$col];
                } else {
                    $footer_total_val = $footer_total_arr[$col];
                }

                if ($bloc_col_end[$col]) {
                    $bloc_col_end_class = "xqe_bloc_col_separator";
                } else {
                    $bloc_col_end_class = "";
                }

                $col_categ = AfwShowHelper::statsColCategory($col);

                if ($class_xqe_col) {
                    $class_xqe      = "xqe_hf_${class_xqe_col} xqe_sum_footer_$class_xqe_col";
                    $class_xqe_prop = "class = '$class_xqe $bloc_col_end_class stats_$col categ_$col_categ footer'";
                } else {
                    $class_xqe_prop = "class = '$bloc_col_end_class stats_$col categ_$col_categ footer'";
                }

                self::addOutput("      <th $class_xqe_prop align = '$aligntd'><div class='stats-footer'>$footer_total_val</div></th>");
            }

            self::addOutput("   </tr>");

            // self::addOutput( "log = ".$footer_total_arr["logcount_pp_reg"];

        }
        $footer_titles         = $stats_config['FOOTER_TITLES'];
        if ($footer_titles) {
            self::addOutput("\n<tr>");
            foreach ($stat_trad as $col => $info) {
                if ($class_xqe_col == "x") {
                    $class_xqe_col = "z";
                } else {
                    $class_xqe_col = "x";
                }

                if ($bloc_col_end[$col]) {
                    $bloc_col_end_class = "xqe_bloc_col_separator";
                } else {
                    $bloc_col_end_class = "";
                }

                $col_categ = AfwShowHelper::statsColCategory($col);

                if ($class_xqe_col) {
                    $class_xqe      = "xqe_hf_${class_xqe_col}";
                    $class_xqe_prop = "class = '$class_xqe $bloc_col_end_class stats_$col categ_$col_categ'";
                } else {
                    $class_xqe_prop = "class = '$bloc_col_end_class stats_$col categ_$col_categ'";
                }

                self::addOutput("      <th $class_xqe_prop align = '$aligntd'><div class='stats-header'>$info</div></th>");
            }

            self::addOutput("   </tr>\n");
        }
        self::addOutput("</tfoot>");
        self::addOutput("</table>");


        return self::renderOutput();
    }
}
