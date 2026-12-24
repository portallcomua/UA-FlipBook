<?php
$main=file_get_contents(__DIR__.'/../ua-flipbook.php');
$core=file_get_contents(__DIR__.'/../includes/class-uafb-plugin.php');
$checks=array(
 'plugin header'=>strpos($main,'Plugin Name: UA FlipBook')!==false,
 'shortcode'=>strpos($core,"add_shortcode('ua_flipbook'")!==false,
 'admin capability checks'=>strpos($core,"current_user_can('manage_options')")!==false,
 'nonce verification'=>strpos($core,'check_admin_referer')!==false,
 'PayBox status endpoint'=>strpos($core,'/license/status')!==false,
 'CSV import and export'=>strpos($core,'function export_csv')!==false&&strpos($core,'function import_csv')!==false,
 'path traversal guard'=>strpos($core,"strpos(\$path,'..')")!==false,
 'external PDF importer'=>is_file(__DIR__.'/../includes/class-uafb-importer.php') && strpos(file_get_contents(__DIR__.'/../includes/class-uafb-importer.php'),'CURLOPT_FOLLOWLOCATION => false')!==false,
 'no embedded Freemius SDK'=>strpos($core,'FS_Plugin')===false&&strpos($core,'Freemius\\')===false
);
foreach($checks as $name=>$ok){echo($ok?'[OK] ':'[FAIL] ').$name.PHP_EOL;if(!$ok)exit(1);}
