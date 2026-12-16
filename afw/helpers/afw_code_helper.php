<?php
class AfwCodeHelper
{
    private static function cleanLineCode(string $line)
    {
        $line = str_replace("\n", '', $line);
        $line = htmlentities($line);

        return $line;
    }

    /**
     * Show code lines in html format with line numbers and focus on a specific line if needed
     * @param string|array $file_or_lines file path or array of lines to show
     * @param int $line line number to focus on (1-based index)
     * @param int $lines_before number of lines to show before the focused line
     * @param int $lines_after number of lines to show after the focused line
     * @param string $title title to show above the code block
     * @param string $language language for syntax highlighting (e.g. 'php', 'js', 'html')
     * @param string $focus_class css class to apply to the focused line
     * @return string html code to display the code block
     */
    public static function showCodeLines($file_or_lines, $line = 0, $lines_before = 0, $lines_after = 0, $title = '', $language = 'php', $focus_class = 'line')
    {
        if (!is_array($file_or_lines)) {
            $file = $file_or_lines;
            if (file_exists($file)) {
                $lines = file($file);
                $title .= '<i>modified at ' . date('F d Y H:i:s.', filemtime($file)) . '</i>';
            } else {
                $lines = null;
                $title .= '<i>file not found</i>';
            }
            if ($line)
                $title .= "focus on line $line";
        } else {
            $file = '';
            if (!$title)
                $title = 'Some lines to show';
            $lines = $file_or_lines;
        }

        $html = '';
        $html .= "<code><p>$file $title</p></code>\n";
        $html .= "<ul class=\"code $language\">";

        if ($lines) {
            if ($lines_after)
                $lines_end = $line + $lines_after;
            else
                $lines_end = count(($lines)) - 1;

            if ($lines_before)
                $lines_start = $line - $lines_before;
            else
                $lines_start = 0;

            for ($i = $lines_start; $i <= $lines_end; $i++) {
                if ($i >= 0 && $i < count($lines)) {
                    $line_num = $i + 1;
                    if ($i == $line - 1)
                        $class_line_focus = $focus_class;
                    else
                        $class_line_focus = '';
                    $line_of_code = self::cleanLineCode($lines[$i]);
                    $html .= "<li class='$class_line_focus'><div class='linenum'>$line_num</div>$line_of_code</li>";
                }
            }
        } else {
            $html .= "<li class='empty'><div class='linenum'>00</div>Empty code</li>";
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * @param string $module_code
     * @param string $fileName
     * @param string $php
     * @param string $subFolder
     */

    public static function generatePhpFile($module_code, $fileName, $php, $subFolder, $genFolder = "cache")
    {
        $dir_sep = AfwSession::config("dir_sep", "/");
        $root_www_path = AfwSession::config("root_www_path", AfwSession::config("parent_project_path", "C:/dev-folder"));
        if ($genFolder == "cache") {
            $php_generation_folder = $root_www_path . $dir_sep . ".." . $dir_sep . "cache" . $dir_sep . $module_code . $dir_sep . $subFolder;
        } else {
            $php_generation_folder = AfwSession::config("php_generation_folder", "C:/gen/php");
        }
        $merge_tool = AfwSession::config("merge_tool", "ex winmerge");
        $mv_command = AfwSession::config("mv_command", "mv ");
        $command_lines_arr = [];
        if ($php_generation_folder != "no-gen") {
            $generated_fileName = $php_generation_folder . $dir_sep . $fileName;
            try {
                UfwFileSystem::write($generated_fileName, $php);
            } catch (Exception $e) {
                $mv_command_line = "failed to generate it";
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("error", "failed to write php file $generated_fileName\n");
            } finally {
                $root_module_path = $root_www_path . $dir_sep . $module_code;
                if ($subFolder) $root_module_path .= $dir_sep . $subFolder;
                $destination_fileName = $root_module_path . $dir_sep . $fileName;
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("info", "php file $fileName has been generated under $php_generation_folder \n");
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("info", "  to install the file :");
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("info", "  if the file is not new use your merge tool $merge_tool and do the following command to merge manually : ");
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("help", "  $merge_tool $generated_fileName $destination_fileName <br>\n");
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("info", "  if the file not do the following command line manually : ");
                $command_lines_arr[] = UfwUtils::hzm_format_command_line("help-mv", "  $mv_command$generated_fileName $root_module_path <br>\n");
                $mv_command_line = "$mv_command$generated_fileName $root_module_path";
            }
        } else {
            $mv_command_line = "gen-folder=no-gen";
            $command_lines_arr[] = UfwUtils::hzm_format_command_line("warning", "  file generation disable");
        }

        return [$command_lines_arr, $mv_command_line];
    }
}
