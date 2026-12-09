<?php
declare(strict_types=1);
/** CLI export: read an explicit sandbox and write only the reviewed public projection.
 * Never export accounts, activity, ownership, private configuration, or rewards receipts.
 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../api/lib/mouse-missions-public-preview.php';
$source=$argv[1]??'';
if(!$source||realpath($source)===realpath(__DIR__.'/../db/narrrf_world.sqlite'))throw new RuntimeException('Select the isolated mission sandbox explicitly.');
$db=mmp_open($source);$levels=mmp_levels($db);$db->close();
if(count($levels)!==47||count(array_unique(array_column($levels,'background')))!==47)throw new RuntimeException('Expected exactly 47 unique destinations.');
$data=['preview_date'=>gmdate('Y-m-d'),'levels'=>$levels];
$target=__DIR__.'/../api/config/mouse-missions-public-preview.php';
$json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$php="<?php\n// Public Foundry draft snapshot; regenerate through the CLI exporter after review.\nreturn json_decode(".var_export($json,true).",true,32,JSON_THROW_ON_ERROR);\n";
if(file_put_contents($target,$php)===false)throw new RuntimeException('Preview export failed.');
echo "Exported 47 public draft configurations; no activity or private player data.\n";
