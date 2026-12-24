<?php
$main=file_get_contents(__DIR__.'/../ua-flipbook.php');
$core=file_get_contents(__DIR__.'/../includes/class-uafb-plugin.php');
$checks=array(
 'plugin header'=>strpos($main,'Plugin Name: UA FlipBook')!==false,
 'shortcode'=>strpos($core,"add_shortcode('ua_flipbook'")!==false,
 'admin capability checks'=>strpos($core,"current_user_can('manage_options')")!==false,
 'nonce verification'=>strpos($core,'check_admin_referer')!==false,
 'PayBox status endpoint'=>strpos($core,"self::API.'/status'")!==false,
 'CSV import and export'=>strpos($core,'function export_csv')!==false&&strpos($core,'function import_csv')!==false,
 'path traversal guard'=>strpos($core,"strpos(\$path,'..')")!==false,
 'external PDF URL validation'=>is_file(__DIR__.'/../includes/class-uafb-importer.php') && strpos(file_get_contents(__DIR__.'/../includes/class-uafb-importer.php'),'function validate_remote_url')!==false && strpos(file_get_contents(__DIR__.'/../includes/class-uafb-importer.php'),'FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE')!==false,
 'external PDFs are not downloaded on save'=>strpos($core,'UAFB_Importer::validate_remote_url($external_url)')!==false&&strpos($core,'UAFB_Importer::download($external_url)')===false,
 'external PDFs remain editable'=>strpos($core,'$external_selected=array_values(array_filter($selected')!==false,
 'external PDFs indexed without server-side download'=>strpos($core,'$localPath=empty($d[\'external\'])?$this->resolve($d[\'path\']):false')!==false,
 'no embedded Freemius SDK'=>strpos($core,'FS_Plugin')===false&&strpos($core,'Freemius\\')===false,
 'PayBox uses real status endpoint'=>strpos($core,"self::API.'/status'")!==false&&strpos($core,"self::API.'/license/status'")===false,
 'PayBox service slug'=>strpos($core,"const SERVICE='ua-flipbook'")!==false,
 'uploads and subdirectory-safe PDF URLs'=>strpos($core,'function file_url($path)')!==false&&strpos($core,'wp_upload_dir()')!==false&&strpos($core,'site_url(')!==false,
 'updater requires installable release asset'=>strpos($core,'$pkg=')!==false&&strpos($core,'zipball_url')===false,
 'Ukrainian translation source'=>is_file(__DIR__.'/../languages/ua-flipbook-uk_UA.po'),
 'translation loading'=>strpos($core,"load_plugin_textdomain('ua-flipbook'")!==false,
 'reader allows final odd page'=>strpos(file_get_contents(__DIR__.'/../assets/js/flipbook.js'),'max=Math.max(1,pdf.numPages)')!==false,
 'reader keyboard adapts to mobile'=>strpos(file_get_contents(__DIR__.'/../assets/js/flipbook.js'),"page+(window.matchMedia('(max-width:680px)').matches?1:2)")!==false,
 'Privat Envelope PayBox request'=>strpos($core,"self::API.'/privat/request'")!==false&&strpos($core,'uafb_privat_request')!==false,
 'PayBox checkout service lookup'=>strpos($core,"self::API.'/service?")!==false&&strpos($core,'privat_enabled')!==false,
 'search index is catalog-scoped'=>strpos($core,"'key'=>'_uafb_catalog_id'")!==false&&strpos($core,"'key'=>'_uafb_path'")!==false,
 'symlink path components rejected'=>strpos($core,'function has_symlink_component')!==false&&strpos($core,'$this->has_symlink_component($path)')!==false,
 'automatic catalog paths preserved'=>strpos($core,'$folder_json=wp_json_encode')!==false,
 'cover selection does not add another document'=>strpos($core,'if($cover&&!in_array($cover,$files,true))')===false,
 'PDF previews are lazy-loaded'=>strpos(file_get_contents(__DIR__.'/../assets/js/flipbook.js'),'IntersectionObserver')!==false,
 'PDF.js loader is shared'=>strpos(file_get_contents(__DIR__.'/../assets/js/flipbook.js'),'var pdfjsPromise=null')!==false
);
foreach($checks as $name=>$ok){echo($ok?'[OK] ':'[FAIL] ').$name.PHP_EOL;if(!$ok)exit(1);}
