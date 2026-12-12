<?php
declare(strict_types=1);

/**
 * Count only verified collection assets in a complete paginated DAS response.
 * The transport is injected; this function never selects credentials, writes a
 * database, links an account, grants a role, or contacts a provider on its own.
 * A malformed, truncated or unavailable scan is unknown rather than zero.
 */
function holder_scan_wallet(string $wallet, array $collections, callable $fetchPage, int $pageSize=100, int $maxPages=100, bool $allowReportedGroups=false): array
{
    $unknown=['complete'=>false,'counts'=>null,'reason'=>'scan_unavailable'];
    if ($wallet==='' || $pageSize<1 || $pageSize>1000 || $maxPages<1 || $maxPages>1000 || !isset($collections['genesis'],$collections['vip']) || $collections['genesis']===$collections['vip']) return $unknown;
    $counts=['genesis'=>0,'vip'=>0];$genesisIds=[];$seen=[];$assurance=$allowReportedGroups?'provider_reported':'verified';
    for($page=1;$page<=$maxPages;$page++) {
        try { $response=$fetchPage($wallet,$page,$pageSize); } catch (Throwable $e) { return $unknown; }
        if (!is_array($response) || !isset($response['items']) || !is_array($response['items']) || !array_is_list($response['items']) || count($response['items'])>$pageSize) return $unknown;
        foreach($response['items'] as $item) {
            if (!is_array($item) || !is_string($item['id']??null) || $item['id']==='' || isset($seen[$item['id']]) || !is_array($item['ownership']??null) || ($item['ownership']['owner']??null)!==$wallet || !is_array($item['grouping']??null)) return $unknown;
            $seen[$item['id']]=true;$matches=[];
            if (isset($item['burnt']) && !is_bool($item['burnt'])) return $unknown;
            if (($item['burnt']??false)===true) continue;
            foreach($item['grouping'] as $group) {
                if (!is_array($group) || !is_string($group['group_key']??null) || !is_string($group['group_value']??null)) return $unknown;
                if ($group['group_key']==='collection' && in_array($group['group_value'],$collections,true)) {
                    // Helius can omit this field. Only a report-only caller may
                    // accept the provider's grouping; never label it verified.
                    if (($group['verified']??null)!==true) {
                        if (!$allowReportedGroups || array_key_exists('verified',$group)) return $unknown;
                        $assurance='provider_reported';
                    }
                    $matches[]=$group['group_value'];
                }
            }
            $matches=array_values(array_unique($matches));
            if(count($matches)>1)return $unknown;
            if(count($matches)===1)foreach($collections as $kind=>$address)if($matches[0]===$address){$counts[$kind]++;if($kind==='genesis')$genesisIds[]=$item['id'];}
        }
        if(count($response['items'])<$pageSize)return ['complete'=>true,'counts'=>$counts,'genesis_ids'=>$genesisIds,'reason'=>null,'assurance'=>$assurance];
    }
    return $unknown;
}
