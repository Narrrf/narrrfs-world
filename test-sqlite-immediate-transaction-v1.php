<?php
declare(strict_types=1);
// Disposable SQLite only; no application database, network or live transactions.
require __DIR__.'/api/config/database.php';
function txn_check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$p=new PDO('sqlite::memory:');$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$p->exec('PRAGMA foreign_keys=ON');
$p->exec('CREATE TABLE parent(id INTEGER PRIMARY KEY)');
$p->exec('CREATE TABLE child(parent_id INTEGER REFERENCES parent(id) DEFERRABLE INITIALLY DEFERRED)');
narrrfs_sqlite_begin_immediate($p);$p->exec('INSERT INTO child VALUES(7)');
try {narrrfs_sqlite_commit($p);throw new RuntimeException('invalid commit succeeded');}
catch(PDOException $e){txn_check(narrrfs_sqlite_in_transaction($p),'failed commit lost tracked transaction');}
narrrfs_sqlite_rollback($p);
txn_check(!narrrfs_sqlite_in_transaction($p),'rollback did not clear tracked transaction');
txn_check((int)$p->query('SELECT COUNT(*) FROM child')->fetchColumn()===0,'failed commit retained partial writes');
narrrfs_sqlite_begin_immediate($p);$p->exec('INSERT INTO parent VALUES(7)');narrrfs_sqlite_commit($p);
txn_check((int)$p->query('SELECT COUNT(*) FROM parent')->fetchColumn()===1,'successful commit failed');
$p->beginTransaction();txn_check(narrrfs_sqlite_in_transaction($p),'native transaction not detected');
$p->exec('INSERT INTO parent VALUES(8)');narrrfs_sqlite_rollback($p);
txn_check((int)$p->query('SELECT COUNT(*) FROM parent')->fetchColumn()===1,'native rollback failed');
$temp=new PDO('sqlite::memory:');$temp->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
narrrfs_sqlite_begin_immediate($temp);unset($temp);gc_collect_cycles();
$next=new PDO('sqlite::memory:');txn_check(!narrrfs_sqlite_in_transaction($next),'stale PDO object marker reused');
echo "PASS immediate transaction helper: failed commit rollback, atomicity, PDO compatibility and lifecycle.\n";
