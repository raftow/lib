<?php
$file_dir_name = dirname(__FILE__);
require_once("$file_dir_name/../afw/helpers/afw_barcode_helper.php");
$code = $_GET["code"];
return AfwBarcodeHelper::printBarcode($code);
