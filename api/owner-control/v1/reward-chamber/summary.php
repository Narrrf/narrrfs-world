<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.reward_chamber.read.v1');
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../lib/owner-reward-chamber-v1.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, max-age=0');
try { $db=new SQLite3(getDatabasePath(),SQLITE3_OPEN_READONLY); echo json_encode(['success'=>true,'version'=>1,'data'=>orc_summary($db)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES); }
catch(Throwable){ http_response_code(503); echo json_encode(['success'=>false,'error'=>'reward_chamber_unavailable']); }
finally { if(isset($db)&&$db instanceof SQLite3)$db->close(); }
