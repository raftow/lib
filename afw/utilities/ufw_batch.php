<?php
    class UfwBatch 
	{
        private static $errors_arr = array();
        private static $warnings_arr = array();
        private static $infos_arr = array();

        private static $echo=false;

        /*
        what's this ???
        public static function bt($string, $lang="ar")
        {
            global $book_translation;
                
            if($book_translation[$lang][$string])  return $book_translation[$lang][$string];
            
            $string_tr = "[[$string]]";
            //echo $string_tr;
            return $string_tr;
        }*/

        public static function disableEcho()
        {
            return self::$echo=false;
        }

        public static function enableEcho()
        {
            return self::$echo=true;
        }

        public static function debugg(string $string)
        {
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "white")."\n";
            self::echo_batch($echo_text);
            return $echo_text; 
        }

        public static function debuggArray(array $arr)
        {
            self::print_debugg("[");
            foreach($arr as $key => $str)
            {
                $string = "  $key => $str ";
                self::print_debugg($string);
            }
            self::print_debugg("]");
        }
        
        public static function print_debugg(string $string)
        {
            return self::debugg($string);
        }

        public static function print_the_log()
        {
            return self::debugg(AfwSession::getLog());
        }

        public static function print_custom(string $type, string $string)
        {
            if($type=="debugg") return self::print_debugg($string);
            if($type=="sql") return self::print_sql($string);
            if($type=="error") return self::print_error($string);
            if($type=="warning") return self::print_warning($string);
            if($type=="info") return self::print_info($string);
            if($type=="important") return self::print_important($string);
            if($type=="comment") return self::print_comment($string);
        }

        public static function print_comment(string $string, $prefix_comment="-- ")
        {
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($prefix_comment.$string, $foreground_color = "black", $background_color = "green")."\n";
            self::echo_batch($echo_text);
            return $echo_text; 
        }

        public static function print_hard_sql(string $string)
        {
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "light_green")."\n";
            self::echo_batch($echo_text);
            return $echo_text; 
        }

        public static function print_sql(string $string)
        {
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "yellow")."\n";
            self::echo_batch($echo_text);
            return $echo_text; 
        }
        
        public static function print_error(string $string)
        {
            self::$errors_arr[] = $string;
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "white", $background_color = "red")."\n";
            self::echo_batch($echo_text);
            return $echo_text;
        }
        
        
        public static function print_warning(string $string)
        {
            self::$warnings_arr[] = $string;
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "light_purple")."\n";
            self::echo_batch($echo_text);
            return $echo_text;
        }
        
        public static function print_info(string $string)
        {
            self::$infos_arr[] = $string;
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "light_green")."\n";
            self::echo_batch($echo_text);
            return $echo_text;
        }

        public static function print_array(string $name, array $arr)
        {
            self::$infos_arr[] = $string = $name." : ".var_export($arr, true);
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "light_green")."\n";
            self::echo_batch($echo_text);
            return $echo_text;
        }



        

        public static function getInfos($sep=null)
        {
            if($sep) return implode($sep, self::$infos_arr);
            else return self::$infos_arr;
        }

        public static function getErrors($sep=null)
        {
            if($sep) return implode($sep, self::$errors_arr);
            else return self::$errors_arr;
        }

        public static function getWarnings(string $sep='')
        {
            if($sep) return implode($sep, self::$warnings_arr);
            else return self::$warnings_arr;
        }
        
        public static function print_important(string $string)
        {
            // -- hzmc
            $echo_text = UfwBatchColors::getColoredString($string, $foreground_color = "white", $background_color = "blue")."\n";
            self::echo_batch($echo_text);
            return $echo_text;
        }

        public static function echo_batch(string $string)
        {
            if(self::$echo) echo date("Y-m-d H:i:s")." : ".$string;
        }


        /*****************     TABLES AND HTML */
        
        public static function print_separator(array $header, $colors=null)
        {
            foreach($header as $col => $size)
            {
            echo "+".str_pad("-", $size,"-");
            }
            echo "+\n";
        }
        
        public static function print_header(array $header, $colors=null)
        {
            self::print_separator($header, $colors);
            foreach($header as $col => $size)
            {
            echo "|".str_pad($col, $size);
            }
            echo "|\n";
            self::print_separator($header, $colors);
        }
        
        public static function print_row(array $header, array $row, $colors=null)
        {
            // -- hzmc
            
            list($color_row, $bg_color_row) = self::get_row_color_from_color_rules($colors, $row);
            
            $row_text = "";
            
            foreach($header as $col => $size)
            {
            $row_text .= "|".str_pad($row[$col], $size);
            }
            $row_text .= "|";
            
            if($color_row) echo UfwBatchColors::getColoredString($row_text, $color_row, $bg_color_row)."\n";
            else echo $row_text."\n";
        }

        public static function print_simpler_row(array $row)
        {
            // -- hzmc
            $row_text = "";
            
            foreach($row as $col => $vv)
            {
                if(!is_numeric($col)) $row_text .= "$col = $vv \n";
            }
            
            echo $row_text;
        }
        
        public static function get_row_color_from_color_rules(array $colors, array $row)
        {
            global $print_debugg;
            
            $color = null;
            $bg_color = null;
            
            foreach($colors as $rule => $color_rule)
            {
                //if($print_debugg) self::print_debugg("rule $rule colors => ".var_export($color_rule["colors"],true));
                
                $val_coloring = $row[$color_rule["col"]];
                if($color_rule["code"]=="val_of_col")
                {
                    $color = isset($color_rule["colors"][$val_coloring]) ? $color_rule["colors"][$val_coloring] : $color;
                    $bg_color = isset($color_rule["bg_colors"][$val_coloring]) ? $color_rule["bg_colors"][$val_coloring] : $bg_color;
                }
                
                if(($color_rule["code"]=="min_val_to_color") or ($color_rule["code"]=="borne_sup"))
                {
                    
                    foreach($color_rule["bg_colors"] as $borne_sup => $triggered_color)
                    {
                        if($val_coloring >= $borne_sup) 
                        {
                            $bg_color = $triggered_color;
                        }
                    }
                    
                    foreach($color_rule["colors"] as $borne_sup => $triggered_color)
                    {
                        if($val_coloring >= $borne_sup) 
                        {
                            $color = $triggered_color;
                        }
                    }
                }
                
                if(($color_rule["code"]=="max_val_to_col") or ($color_rule["code"]=="borne_inf"))
                {
                    foreach($color_rule["bg_colors"] as $borne_inf => $triggered_color)
                    {
                        if($val_coloring <= $borne_inf) $bg_color = $triggered_color;
                    }
                    
                    foreach($color_rule["colors"] as $borne_inf => $triggered_color)
                    {
                        if($val_coloring <= $borne_inf) $color = $triggered_color;
                    }
                }
            }
            
            return array($color, $bg_color);
        
        }
        
        
        public static function print_data(array $header, array $data, $colors=null)
        {
            self::print_header($header, $colors);
            foreach($data as $row)
            {
                self::print_row($header,$row, $colors);
            }
            self::print_separator($header, $colors);
        }
        
        
        /* html showing */
        public static function html_header(array $header, $colors=null)
        {
            $html_header = "<tr>";
            foreach($header as $col => $size)
            {
                $html_header .= "<th style='color: white;background-color: #1283cf;text-align: center;'><b>$col</b></th>";
            }
            $html_header .= "</tr>";
            
            return $html_header;
        }
        
        public static function html_row(array $header, array $row, $colors=null)
        {
            // -- hzmc
            
            list($color_row, $bg_color_row) = self::get_row_color_from_color_rules($colors, $row);
            
            $row_text = "<tr style='color=[color] !important;background-color:[bgcolor] !important;'>";
            
            foreach($header as $col => $size)
            {
            $val_col = $row[$col];
            $row_text .= "<td>$val_col</td>";
            }
            $row_text .= "</tr>";
            
            if($color_row or $bg_color_row) $row_text = UfwBatchColors::getColoredHtml($row_text, $color_row, $bg_color_row);
            
            return $row_text;
            
        }
        
        public static function html_data(array $header, array $data, $colors=null)
        {
            $html = "<table cellpadding=\"4\" cellspacing=\"3\" width=\"80%\" style='font-size:18px;font-family:calibri'>";
            $html .= "<header>";
            $html .= self::html_header($header, $colors);
            $html .= "</header>";
            $html .= "<body>";
            foreach($data as $row)
            {
                $html .= self::html_row($header,$row, $colors);
            }
            $html .= "</body>";
            $html .= "</table>";
            
            return $html;
        }


        public static function emailError(string $project_code, string $project, string $error, $language="en", $dir="ltr")
        {
            global $send_from, $email_admin, $email_errors;
            if($email_errors)
            {
                    $subject = "FAILED : $project, Please support !";
                    $now_timestamp = date("Y-m-d H:i:s");
                    
                    $body = array();
                    $body[] = headerMail($dir);
                    $body[] = "<h3>$subject</h3>";
                    $body[] = "time of run : $now_timestamp";
                    $body[] = "<h4><b>$project failed with the following error :</b></h4>";
                    $body[] = "<h5 style='color:red'>$error</h5>";
                    $body[] = footerMail();
                    
                    $res = UfwMailer::hzmMail($project_code,"$project_code-error-$now_timestamp",$email_admin,$subject,$body, $send_from, $format="html", $language);
            }
            else
            {
                    $res = array();
                    $res["result"] = false;
                    $res["error"] = "option email_errors is not enabled in configuration";
            }

            return $res;
            
        }

        public static final function retrieve(AFWObject $obj, array $array)
        {
            $tableau = [];
            $k = 0;
            $all_real_fields = AfwStructureHelper::getAllRealFields($obj);
            foreach ($array as $object) {
                foreach ($all_real_fields as $attribute) {
                    $structure = AfwStructureHelper::getStructureOf($object, $attribute);
                    if ($structure['RETRIEVE']) {
                        $tableau[$k][$attribute] = $object->decode($attribute);
                    }
                }
                $k++;
            }
            $separator = '';
            $header = '';
            $tabColSizes = [];
            $tabHeader = [];
            foreach ($tableau as $i => $row) {
                foreach ($tableau[$i] as $col => $val) {
                    $tabHeader[$col] = $col;
                    if (!$tabColSizes[$col]) {
                        $tabColSizes[$col] = 1;
                    }
                    if ($tabColSizes[$col] < strlen($val) + 2) {
                        $tabColSizes[$col] = strlen($val) + 2;
                    }
                    if ($tabColSizes[$col] < strlen($col) + 2) {
                        $tabColSizes[$col] = strlen($col) + 2;
                    }
                }
            }
            foreach ($tabHeader as $champ => $colTit) {
                $separator .= '+' . str_repeat('-', $tabColSizes[$champ]);
                $header .= '|' . str_pad($colTit, $tabColSizes[$champ], ' ');
            }
            $separator .= '+';
            $header .= '|';
            $print = "\n" . $separator . "\n" . $header . "\n" . $separator . "\n";
            foreach ($tableau as $ii => $rowData) {
                $content = '';
                foreach ($tabHeader as $champ => $colTit) {
                    $content .=
                        '|' . str_pad($rowData[$champ], $tabColSizes[$champ], ' ');
                }
                $content .= "|\n";
                $print .= $content;
            }
            $print .= $separator . "\n";
            AFWDebugg::print_str($print, 'inf');
        }
    }
    
    
    
?>