<?php
declare(strict_types=1);
/** Compatibility bridge for legacy profile readers. Without the separately
 * installed mission migration it is a no-op; no table or permanent state is created.
 */
function mouse_missions_filter_support(PDO $db,array $items): array {
    $exists=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='tbl_mouse_mission_item_locks'")->fetchColumn();
    if(!$exists)return $items;
    $ids=$db->query("SELECT resource_id FROM tbl_mouse_mission_item_locks WHERE kind='genetic'")->fetchAll(PDO::FETCH_COLUMN);
    $reserved=array_fill_keys(array_map('strval',$ids),true);
    return array_values(array_filter($items,fn($item)=>!isset($reserved[(string)($item['genetic_item_id']??'')])));
}
