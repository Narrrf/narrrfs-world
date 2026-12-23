<?php
declare(strict_types=1);
ob_start(); require __DIR__.'/test-christmas-advent-2026-v1-engine.php'; ob_end_clean();
$path=x26_temp_db_path(); $db=null;
try {
 $db=x26_init_db($path);
 $db->exec(file_get_contents(__DIR__.'/db/migrations/20261223_christmas_advent_completion_v1.sql'));
 $db->exec("INSERT INTO tbl_store_items(item_id,item_name,is_active,quantity) VALUES(62,'Narrrf Genesis NFT Road to 2k',1,10)");
 $u='100000000000000001'; $v='100000000000000002'; $w='100000000000000003';
 $db->exec("INSERT INTO tbl_users VALUES('$u','all'),('$v','missed'),('$w','retry')");
 x26_publish_draft($db,x26_make_draft());
 for($d=1;$d<=23;$d++) {
  $at=new DateTimeImmutable(sprintf('2026-12-%02d 12:00:00 Europe/Vienna',$d));
  christmas26_claim_execute_v1($db,$u,$at,'active',null,fn($min,$max)=>$min);
  if($d!==7) christmas26_claim_execute_v1($db,$v,$at,'active',null,fn($min,$max)=>$min);
  christmas26_claim_execute_v1($db,$w,$at,'active',null,fn($min,$max)=>$min);
 }
 $at=new DateTimeImmutable('2026-12-24 12:00:00 Europe/Vienna');
 $winner=christmas26_claim_execute_v1($db,$u,$at,'active',null,fn($min,$max)=>$min);
 $missed=christmas26_claim_execute_v1($db,$v,$at,'active',null,fn($min,$max)=>$min);
 if(($winner['completion_reward']['item_id']??null)!==62 || isset($missed['completion_reward'])) throw new RuntimeException('actual claim eligibility failed');
 $again=christmas26_claim_execute_v1($db,$u,$at,'active');
 if(($again['completion_reward']['item_id']??null)!==62 || (int)$db->querySingle("SELECT quantity FROM tbl_user_inventory WHERE user_id='$u' AND item_id=62")!==1) throw new RuntimeException('actual claim replay failed');
 if((int)$db->querySingle("SELECT COUNT(*) FROM tbl_user_inventory WHERE user_id='$v' AND item_id=62")!==0) throw new RuntimeException('missed user awarded');
 $db->exec('UPDATE tbl_store_items SET is_active=0 WHERE item_id=62');
 $pending=christmas26_claim_execute_v1($db,$w,$at,'active',null,fn($min,$max)=>$min);
 if(isset($pending['completion_reward']) || (int)$db->querySingle("SELECT COUNT(*) FROM tbl_christmas_advent_2026_claims WHERE user_id='$w'")!==24) throw new RuntimeException('item outage must preserve daily claim');
 $db->exec('UPDATE tbl_store_items SET is_active=1 WHERE item_id=62');
 $db->exec('BEGIN IMMEDIATE'); $recovered=christmas26_completion_grant_locked($db,$w); $db->exec('COMMIT');
 if(($recovered['item_id']??null)!==62 || (int)$db->querySingle("SELECT quantity FROM tbl_user_inventory WHERE user_id='$w' AND item_id=62")!==1) throw new RuntimeException('pending completion recovery failed');
 echo "PASS actual 24-day claim flow, missed day, stored receipt and replay\n";
} finally { if($db) $db->close(); @unlink($path); }
