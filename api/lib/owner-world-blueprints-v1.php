<?php
declare(strict_types=1);

/**
 * Owner Control 3D World, Enemy AI & ABC Glyph Foundry V1 domain service.
 *
 * Validates, stores, versions, audits, and publishes modular Three.js room
 * blueprints (blueprint_schema_v1) in tbl_threejs_world_blueprints using
 * SQLite BEGIN IMMEDIATE, optimistic edit fingerprints, and immutable
 * audit + idempotency receipts.
 *
 * Never mutates player scores, DSPOINC ledgers, Genesis ownership, traits,
 * or player inventories.
 */
final class OwnerWorldBlueprintException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $publicCode)
    {
        parent::__construct($publicCode);
    }
}

const NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION = 'blueprint_schema_v1';
const NARRRFS_WORLD_BLUEPRINT_MAX_JSON_BYTES = 65536;
const NARRRFS_WORLD_BLUEPRINT_RECEIPT_TTL_SECONDS = 900;
const NARRRFS_WORLD_BLUEPRINT_MAX_STANDARD_ENEMIES = 16;
const NARRRFS_WORLD_BLUEPRINT_MAX_PREMIUM_BOSSES = 1;
const NARRRFS_WORLD_BLUEPRINT_MAX_GLYPHS = 24;

const NARRRFS_WORLD_STANDARD_ENEMY_IDS = [
    'l4_alien', 'l4_blue_demon', 'l4_demon', 'l4_mushroom_king',
    'l4_dino', 'l4_orc', 'l4_orc_skull', 'l4_yeti',
    'l4_ninja', 'l4_tribal', 'l4_cactoro', 'l4_frog',
    'l4_bunny', 'l4_monkroose', 'l4_birb', 'l4_fish',
    'blob_alien', 'blob_wizard', 'blob_spiky', 'blob_green',
    'blob_pink', 'blob_mushnub',
    'fly_dragon', 'fly_ghost_skull', 'fly_alpaking', 'fly_armabee',
    'fly_goleling', 'fly_squidle', 'fly_hywirl',
    'invader_red', 'armed_tree',
];

const NARRRFS_WORLD_PREMIUM_BOSS_IDS = [
    'phoenix', 'phoenix_gold', 'alien_spider', 'destroyer', 'god_cake',
];

const NARRRFS_WORLD_ALLOWED_ARCHETYPES = [
    'patrol_guard', 'wave_chaser', 'ranged_flyer', 'riddle_trial_boss',
];

function narrrfs_owner_world_fetch_one(SQLite3Stmt $stmt): ?array
{
    $res = $stmt->execute();
    if (!$res instanceof SQLite3Result) {
        throw new RuntimeException('World blueprint query failed.');
    }
    $row = $res->fetchArray(SQLITE3_ASSOC);
    $res->finalize();
    return is_array($row) ? $row : null;
}

function narrrfs_owner_world_actor(string $actor): string
{
    if (!preg_match('/^\d{17,20}$/D', $actor)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_actor');
    }
    return $actor;
}

function narrrfs_owner_world_idempotency(array $input): string
{
    $key = $input['idempotency_key'] ?? null;
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_idempotency_key');
    }
    return $key;
}

function narrrfs_owner_world_binary(mixed $value, string $field): int
{
    if ($value === true || $value === 1 || $value === '1') {
        return 1;
    }
    if ($value === false || $value === 0 || $value === '0') {
        return 0;
    }
    throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
}

function narrrfs_owner_world_clean_text(mixed $raw, string $field, int $minLen, int $maxLen): string
{
    if (!is_string($raw)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
    }
    $trimmed = trim($raw);
    if (preg_match('/[\x00-\x1F\x7F]/u', $trimmed) === 1) {
        throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
    }
    $len = function_exists('mb_strlen') ? mb_strlen($trimmed, 'UTF-8') : strlen($trimmed);
    if ($len < $minLen || $len > $maxLen) {
        throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
    }
    return $trimmed;
}

function narrrfs_owner_world_num(mixed $val, float $min, float $max, string $field): float
{
    if (!is_int($val) && !is_float($val)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
    }
    $f = (float)$val;
    if (!is_finite($f) || $f < $min || $f > $max) {
        throw new OwnerWorldBlueprintException(400, 'invalid_' . $field);
    }
    return round($f, 3);
}

function narrrfs_owner_world_normalize_level_id(mixed $raw): string
{
    if (!is_string($raw)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_parent_level_id');
    }
    $upper = strtoupper(trim($raw));
    if (in_array($upper, ['LEVEL1', 'LEVEL2', 'LEVEL3', 'LEVEL4', 'LEVEL5', 'LEVEL6'], true)) {
        return $upper;
    }
    if (preg_match('/^WORLD_[A-Z0-9_]{2,48}$/D', $upper) === 1) {
        return $upper;
    }
    throw new OwnerWorldBlueprintException(400, 'invalid_parent_level_id');
}

/**
 * Strictly validate and normalize a blueprint_schema_v1 object.
 *
 * @return array{blueprint:array<string,mixed>,json:string,standard_count:int,premium_count:int,glyph_count:int}
 */
function narrrfs_owner_world_validate_blueprint(mixed $rawBp): array
{
    if (!is_array($rawBp) || array_is_list($rawBp)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_blueprint_object');
    }
    if (($rawBp['schemaVersion'] ?? null) !== NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION) {
        throw new OwnerWorldBlueprintException(400, 'invalid_schema_version');
    }

    $bpId = narrrfs_owner_world_clean_text($rawBp['id'] ?? null, 'blueprint_id', 3, 80);
    if (!preg_match('/^[A-Za-z0-9_-]{3,80}$/D', $bpId)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_blueprint_id');
    }

    $parentLevelId = narrrfs_owner_world_normalize_level_id($rawBp['parentLevelId'] ?? null);
    $title = narrrfs_owner_world_clean_text($rawBp['title'] ?? null, 'title', 2, 100);
    $introToast = isset($rawBp['introToast']) && is_string($rawBp['introToast']) && trim($rawBp['introToast']) !== ''
        ? narrrfs_owner_world_clean_text($rawBp['introToast'], 'intro_toast', 1, 240)
        : ('🔤 ' . $title);

    $rawRoom = $rawBp['room'] ?? [];
    if (!is_array($rawRoom)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_room');
    }
    $rawMode = $rawRoom['mode'] ?? 'subroom';
    $roomMode = in_array($rawMode, ['subroom', 'outdoor_overlay'], true) ? $rawMode : 'subroom';
    $width = narrrfs_owner_world_num($rawRoom['width'] ?? 56, 24, 180, 'room_width');
    $depth = narrrfs_owner_world_num($rawRoom['depth'] ?? 56, 24, 180, 'room_depth');
    $height = narrrfs_owner_world_num($rawRoom['height'] ?? 16, 8, 40, 'room_height');

    $rawTheme = is_array($rawRoom['theme'] ?? null) ? $rawRoom['theme'] : [];
    $theme = [
        'floorColor' => (int)narrrfs_owner_world_num($rawTheme['floorColor'] ?? 0x15192b, 0, 0xffffff, 'theme_color'),
        'ceilingColor' => (int)narrrfs_owner_world_num($rawTheme['ceilingColor'] ?? 0x0b0e1a, 0, 0xffffff, 'theme_color'),
        'wallColor' => (int)narrrfs_owner_world_num($rawTheme['wallColor'] ?? 0x222842, 0, 0xffffff, 'theme_color'),
        'pillarColor' => (int)narrrfs_owner_world_num($rawTheme['pillarColor'] ?? 0x313a5e, 0, 0xffffff, 'theme_color'),
        'torchColor' => (int)narrrfs_owner_world_num($rawTheme['torchColor'] ?? 0x38bdf8, 0, 0xffffff, 'theme_color'),
        'fogColor' => (int)narrrfs_owner_world_num($rawTheme['fogColor'] ?? 0x070b19, 0, 0xffffff, 'theme_color'),
        'fogDensity' => narrrfs_owner_world_num($rawTheme['fogDensity'] ?? 0.021, 0, 0.15, 'fog_density'),
    ];

    $rawGate = is_array($rawBp['entryGate'] ?? null) ? $rawBp['entryGate'] : [];
    $entryGate = [
        'initiallyUnlocked' => !empty($rawGate['initiallyUnlocked']),
        'guardianName' => narrrfs_owner_world_clean_text($rawGate['guardianName'] ?? 'Guardian', 'guardian_name', 1, 80),
        'guardianDx' => narrrfs_owner_world_num($rawGate['guardianDx'] ?? 70, -250, 250, 'guardian_dx'),
        'guardianDz' => narrrfs_owner_world_num($rawGate['guardianDz'] ?? -70, -250, 250, 'guardian_dz'),
        'interactRadius' => narrrfs_owner_world_num($rawGate['interactRadius'] ?? 15.5, 2, 40, 'interact_radius'),
        'requiredItemQuery' => narrrfs_owner_world_clean_text($rawGate['requiredItemQuery'] ?? 'any', 'required_item_query', 1, 120),
        'requiredItemLabel' => narrrfs_owner_world_clean_text($rawGate['requiredItemLabel'] ?? 'Any Genetic Relic', 'required_item_label', 1, 140),
        'allowExplorerFallback' => ($rawGate['allowExplorerFallback'] ?? true) !== false,
        'hintText' => narrrfs_owner_world_clean_text($rawGate['hintText'] ?? 'A hidden chamber lies nearby.', 'hint_text', 1, 200),
        'confirmText' => narrrfs_owner_world_clean_text($rawGate['confirmText'] ?? 'Unseal the chamber arch?', 'confirm_text', 1, 200),
    ];

    $rawEntryPortal = is_array($rawBp['entryPortal'] ?? null) ? $rawBp['entryPortal'] : [];
    $entryPortal = [
        'dx' => narrrfs_owner_world_num($rawEntryPortal['dx'] ?? 0, -250, 250, 'portal_dx'),
        'dz' => narrrfs_owner_world_num($rawEntryPortal['dz'] ?? -78.2, -250, 250, 'portal_dz'),
        'rotationY' => narrrfs_owner_world_num($rawEntryPortal['rotationY'] ?? 0, -7, 7, 'portal_rot'),
        'triggerRadius' => narrrfs_owner_world_num($rawEntryPortal['triggerRadius'] ?? 4.2, 1.5, 12, 'portal_radius'),
    ];

    $rawOutRet = is_array($rawBp['outdoorReturnSpawn'] ?? null) ? $rawBp['outdoorReturnSpawn'] : [];
    $outdoorReturnSpawn = [
        'dx' => narrrfs_owner_world_num($rawOutRet['dx'] ?? $entryPortal['dx'], -250, 250, 'return_dx'),
        'dz' => narrrfs_owner_world_num($rawOutRet['dz'] ?? ($entryPortal['dz'] + 10), -250, 250, 'return_dz'),
    ];

    $rawSpawn = is_array($rawBp['playerSpawn'] ?? null) ? $rawBp['playerSpawn'] : [];
    $playerSpawn = [
        'x' => narrrfs_owner_world_num($rawSpawn['x'] ?? 0, -90, 90, 'spawn_x'),
        'z' => narrrfs_owner_world_num($rawSpawn['z'] ?? 16.5, -90, 90, 'spawn_z'),
    ];

    $rawRet = is_array($rawBp['returnPortal'] ?? null) ? $rawBp['returnPortal'] : [];
    $returnPortal = [
        'x' => narrrfs_owner_world_num($rawRet['x'] ?? 0, -90, 90, 'return_portal_x'),
        'z' => narrrfs_owner_world_num($rawRet['z'] ?? 24.8, -90, 90, 'return_portal_z'),
    ];

    $pillars = [];
    $rawPillars = $rawBp['pillars'] ?? [];
    if (!is_array($rawPillars) || count($rawPillars) > 40) {
        throw new OwnerWorldBlueprintException(422, 'too_many_pillars');
    }
    foreach ($rawPillars as $p) {
        if (!is_array($p)) {
            throw new OwnerWorldBlueprintException(400, 'invalid_pillar');
        }
        $pillars[] = [
            'x' => narrrfs_owner_world_num($p['x'] ?? 0, -90, 90, 'pillar_x'),
            'z' => narrrfs_owner_world_num($p['z'] ?? 0, -90, 90, 'pillar_z'),
            'radius' => narrrfs_owner_world_num($p['radius'] ?? 1.35, 0.4, 8, 'pillar_radius'),
            'height' => narrrfs_owner_world_num($p['height'] ?? $height, 2, 40, 'pillar_height'),
        ];
    }

    $torches = [];
    $rawTorches = $rawBp['torches'] ?? [];
    if (!is_array($rawTorches) || count($rawTorches) > 16) {
        throw new OwnerWorldBlueprintException(422, 'too_many_torches');
    }
    foreach ($rawTorches as $t) {
        if (!is_array($t)) {
            throw new OwnerWorldBlueprintException(400, 'invalid_torch');
        }
        $torches[] = [
            'x' => narrrfs_owner_world_num($t['x'] ?? 0, -90, 90, 'torch_x'),
            'y' => narrrfs_owner_world_num($t['y'] ?? 5, 0.5, 35, 'torch_y'),
            'z' => narrrfs_owner_world_num($t['z'] ?? 0, -90, 90, 'torch_z'),
            'color' => (int)narrrfs_owner_world_num($t['color'] ?? $theme['torchColor'], 0, 0xffffff, 'torch_color'),
            'intensity' => narrrfs_owner_world_num($t['intensity'] ?? 2.3, 0.2, 8, 'torch_intensity'),
            'distance' => narrrfs_owner_world_num($t['distance'] ?? 34, 4, 90, 'torch_distance'),
        ];
    }

    $hazards = [];
    $rawHazards = $rawBp['hazards'] ?? [];
    if (!is_array($rawHazards) || count($rawHazards) > 24) {
        throw new OwnerWorldBlueprintException(422, 'too_many_hazards');
    }
    foreach ($rawHazards as $hz) {
        if (!is_array($hz)) {
            throw new OwnerWorldBlueprintException(400, 'invalid_hazard');
        }
        $hazards[] = [
            'x' => narrrfs_owner_world_num($hz['x'] ?? 0, -90, 90, 'hazard_x'),
            'z' => narrrfs_owner_world_num($hz['z'] ?? 0, -90, 90, 'hazard_z'),
            'width' => narrrfs_owner_world_num($hz['width'] ?? 5.5, 1, 40, 'hazard_width'),
            'depth' => narrrfs_owner_world_num($hz['depth'] ?? 5.5, 1, 40, 'hazard_depth'),
            'damage' => (int)narrrfs_owner_world_num($hz['damage'] ?? 15, 1, 200, 'hazard_damage'),
            'label' => narrrfs_owner_world_clean_text($hz['label'] ?? 'Hazard Pool', 'hazard_label', 1, 60),
        ];
    }

    // 3D ABC & 0-9 Glyph Riddle
    $glyphRiddle = null;
    $glyphCount = 0;
    if (isset($rawBp['glyphRiddle']) && is_array($rawBp['glyphRiddle'])) {
        $gr = $rawBp['glyphRiddle'];
        $targetWord = strtoupper(trim((string)($gr['targetWord'] ?? 'MICE')));
        if (!preg_match('/^[A-Z0-9]{1,16}$/D', $targetWord)) {
            throw new OwnerWorldBlueprintException(422, 'invalid_glyph_target_word');
        }
        $rawPlacements = $gr['placements'] ?? [];
        if (!is_array($rawPlacements) || count($rawPlacements) > NARRRFS_WORLD_BLUEPRINT_MAX_GLYPHS) {
            throw new OwnerWorldBlueprintException(422, 'too_many_glyph_placements');
        }
        $placements = [];
        foreach ($rawPlacements as $idx => $gp) {
            if (!is_array($gp)) {
                throw new OwnerWorldBlueprintException(400, 'invalid_glyph_placement');
            }
            $ch = strtoupper(trim((string)($gp['char'] ?? '')));
            if (!preg_match('/^[A-Z0-9]$/D', $ch)) {
                throw new OwnerWorldBlueprintException(422, 'invalid_glyph_char');
            }
            $gid = isset($gp['id']) && is_string($gp['id']) && preg_match('/^[A-Za-z0-9_-]{1,48}$/D', $gp['id'])
                ? $gp['id']
                : ('glyph_' . $ch . '_' . $idx);
            $placements[] = [
                'id' => $gid,
                'char' => $ch,
                'x' => narrrfs_owner_world_num($gp['x'] ?? 0, -90, 90, 'glyph_x'),
                'z' => narrrfs_owner_world_num($gp['z'] ?? 0, -90, 90, 'glyph_z'),
            ];
        }
        $glyphCount = count($placements);
        $glyphRiddle = [
            'mode' => in_array($gr['mode'] ?? 'word_spell', ['word_spell', 'any_order_set'], true) ? $gr['mode'] : 'word_spell',
            'targetWord' => $targetWord,
            'clueText' => narrrfs_owner_world_clean_text($gr['clueText'] ?? ('Spell ' . $targetWord . '!'), 'glyph_clue', 1, 200),
            'monumentHeight' => narrrfs_owner_world_num($gr['monumentHeight'] ?? 3.5, 1.2, 12, 'glyph_height'),
            'interactRadius' => narrrfs_owner_world_num($gr['interactRadius'] ?? 4.2, 1.5, 12, 'glyph_radius'),
            'placements' => $placements,
        ];
    }

    // Standard Enemies vs. Premium Apex Bosses (Tier Cap Strictly Enforced Server-Side!)
    $enemies = [];
    $standardCount = 0;
    $premiumCount = 0;
    $rawEnemies = $rawBp['enemies'] ?? [];
    if (!is_array($rawEnemies)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_enemies');
    }
    foreach ($rawEnemies as $idx => $en) {
        if (!is_array($en)) {
            throw new OwnerWorldBlueprintException(400, 'invalid_enemy_entry');
        }
        $modelId = trim((string)($en['modelId'] ?? ''));
        $isStandard = in_array($modelId, NARRRFS_WORLD_STANDARD_ENEMY_IDS, true);
        $isPremium = in_array($modelId, NARRRFS_WORLD_PREMIUM_BOSS_IDS, true);
        if (!$isStandard && !$isPremium) {
            throw new OwnerWorldBlueprintException(422, 'unsupported_enemy_model');
        }
        if ($isPremium) {
            $premiumCount++;
            if ($premiumCount > NARRRFS_WORLD_BLUEPRINT_MAX_PREMIUM_BOSSES) {
                throw new OwnerWorldBlueprintException(422, 'premium_boss_cap_exceeded');
            }
        } else {
            $standardCount++;
            if ($standardCount > NARRRFS_WORLD_BLUEPRINT_MAX_STANDARD_ENEMIES) {
                throw new OwnerWorldBlueprintException(422, 'standard_enemy_cap_exceeded');
            }
        }

        $arch = (string)($en['archetype'] ?? 'patrol_guard');
        if (!in_array($arch, NARRRFS_WORLD_ALLOWED_ARCHETYPES, true)) {
            throw new OwnerWorldBlueprintException(422, 'unsupported_enemy_archetype');
        }

        $ex = narrrfs_owner_world_num($en['x'] ?? 0, -90, 90, 'enemy_x');
        $ez = narrrfs_owner_world_num($en['z'] ?? 0, -90, 90, 'enemy_z');
        $waypoints = [];
        if (isset($en['waypoints']) && is_array($en['waypoints'])) {
            if (count($en['waypoints']) > 16) {
                throw new OwnerWorldBlueprintException(422, 'too_many_waypoints');
            }
            foreach ($en['waypoints'] as $wp) {
                if (!is_array($wp)) {
                    throw new OwnerWorldBlueprintException(400, 'invalid_waypoint');
                }
                $waypoints[] = [
                    'x' => narrrfs_owner_world_num($wp['x'] ?? $ex, -90, 90, 'wp_x'),
                    'z' => narrrfs_owner_world_num($wp['z'] ?? $ez, -90, 90, 'wp_z'),
                ];
            }
        }
        if ($waypoints === []) {
            $waypoints[] = ['x' => $ex, 'z' => $ez];
        }

        $eid = isset($en['id']) && is_string($en['id']) && preg_match('/^[A-Za-z0-9_-]{1,48}$/D', $en['id'])
            ? $en['id']
            : ($modelId . '_' . $idx);

        $enemies[] = [
            'id' => $eid,
            'modelId' => $modelId,
            'name' => narrrfs_owner_world_clean_text($en['name'] ?? 'Guardian', 'enemy_name', 1, 60),
            'archetype' => $arch,
            'x' => $ex,
            'z' => $ez,
            'hp' => (int)narrrfs_owner_world_num($en['hp'] ?? 60, 10, 5000, 'enemy_hp'),
            'moveSpeed' => narrrfs_owner_world_num($en['moveSpeed'] ?? 7.0, 0, 30, 'enemy_move_speed'),
            'chaseSpeed' => narrrfs_owner_world_num($en['chaseSpeed'] ?? 11.5, 0, 35, 'enemy_chase_speed'),
            'aggroRadius' => narrrfs_owner_world_num($en['aggroRadius'] ?? 15.0, 1, 80, 'enemy_aggro'),
            'leashRadius' => narrrfs_owner_world_num($en['leashRadius'] ?? 25.0, 2, 100, 'enemy_leash'),
            'attackRange' => narrrfs_owner_world_num($en['attackRange'] ?? 3.2, 1, 45, 'enemy_attack_range'),
            'attackDamage' => (int)narrrfs_owner_world_num($en['attackDamage'] ?? 18, 1, 250, 'enemy_damage'),
            'attackCooldown' => narrrfs_owner_world_num($en['attackCooldown'] ?? 1.5, 0.4, 10, 'enemy_cooldown'),
            'hoverHeight' => narrrfs_owner_world_num($en['hoverHeight'] ?? 0, 0, 12, 'enemy_hover'),
            'waypoints' => $waypoints,
        ];
    }

    $rawShrine = is_array($rawBp['rewardShrine'] ?? null) ? $rawBp['rewardShrine'] : [];
    $rewardShrine = [
        'enabled' => array_key_exists('enabled', $rawShrine) ? (bool)$rawShrine['enabled'] : true,
        'x' => narrrfs_owner_world_num($rawShrine['x'] ?? 0, -90, 90, 'shrine_x'),
        'z' => narrrfs_owner_world_num($rawShrine['z'] ?? -4, -90, 90, 'shrine_z'),
        'interactRadius' => narrrfs_owner_world_num($rawShrine['interactRadius'] ?? 4.8, 1.5, 14, 'shrine_radius'),
        'title' => narrrfs_owner_world_clean_text($rawShrine['title'] ?? ($title . ' Vault'), 'shrine_title', 1, 100),
        'rewardDspoinc' => (int)narrrfs_owner_world_num($rawShrine['rewardDspoinc'] ?? 25000, 0, 1000000, 'shrine_reward'),
    ];

    $normalized = [
        'schemaVersion' => NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION,
        'id' => $bpId,
        'parentLevelId' => $parentLevelId,
        'title' => $title,
        'introToast' => $introToast,
        'entryGate' => $entryGate,
        'entryPortal' => $entryPortal,
        'outdoorReturnSpawn' => $outdoorReturnSpawn,
        'room' => [
            'mode' => $roomMode,
            'width' => $width,
            'depth' => $depth,
            'height' => $height,
            'theme' => $theme,
        ],
        'playerSpawn' => $playerSpawn,
        'returnPortal' => $returnPortal,
        'pillars' => $pillars,
        'torches' => $torches,
        'hazards' => $hazards,
        'glyphRiddle' => $glyphRiddle,
        'enemies' => $enemies,
        'requireAllEnemiesClearedForShrine' => !empty($rawBp['requireAllEnemiesClearedForShrine']),
        'rewardShrine' => $rewardShrine,
    ];

    $json = json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (strlen($json) > NARRRFS_WORLD_BLUEPRINT_MAX_JSON_BYTES) {
        throw new OwnerWorldBlueprintException(413, 'blueprint_too_large');
    }

    return [
        'blueprint' => $normalized,
        'json' => $json,
        'standard_count' => $standardCount,
        'premium_count' => $premiumCount,
        'glyph_count' => $glyphCount,
    ];
}

function narrrfs_owner_world_fetch_row(SQLite3 $db, int $rowId): ?array
{
    $stmt = $db->prepare(
        'SELECT row_id, blueprint_id, parent_level_id, display_title, schema_version, blueprint_json,
                enemy_standard_count, enemy_premium_count, glyph_count, is_published, sort_order,
                created_by, updated_by, created_at, updated_at
         FROM tbl_threejs_world_blueprints
         WHERE row_id = :row_id LIMIT 1'
    );
    $stmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
    $row = narrrfs_owner_world_fetch_one($stmt);
    $stmt->close();
    return $row;
}

function narrrfs_owner_world_public_item(array $row): array
{
    $decoded = json_decode((string)$row['blueprint_json'], true);
    $fpSource = implode('|', [
        (int)$row['row_id'],
        (string)$row['blueprint_id'],
        (string)$row['parent_level_id'],
        (int)$row['is_published'],
        (int)$row['sort_order'],
        hash('sha256', (string)$row['blueprint_json']),
    ]);
    return [
        'row_id' => (int)$row['row_id'],
        'blueprint_id' => (string)$row['blueprint_id'],
        'parent_level_id' => (string)$row['parent_level_id'],
        'display_title' => (string)$row['display_title'],
        'schema_version' => (string)$row['schema_version'],
        'enemy_standard_count' => (int)$row['enemy_standard_count'],
        'enemy_premium_count' => (int)$row['enemy_premium_count'],
        'glyph_count' => (int)$row['glyph_count'],
        'is_published' => (int)$row['is_published'],
        'sort_order' => (int)$row['sort_order'],
        'updated_at' => (string)($row['updated_at'] ?? ''),
        'edit_fingerprint' => hash('sha256', $fpSource),
        'blueprint' => is_array($decoded) ? $decoded : null,
    ];
}

function narrrfs_owner_world_table_exists(SQLite3 $db): bool
{
    $stmt = $db->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'tbl_threejs_world_blueprints' LIMIT 1");
    $row = narrrfs_owner_world_fetch_one($stmt);
    $stmt->close();
    return $row !== null;
}

/** Owner Control read-only listing with bounded pagination. */
function narrrfs_owner_world_list(SQLite3 $db, array $query = []): array
{
    if (!narrrfs_owner_world_table_exists($db)) {
        return [
            'migration_ready' => false,
            'summary' => ['total' => 0, 'published' => 0, 'drafts' => 0],
            'items' => [],
        ];
    }

    $limit = isset($query['limit']) && is_numeric($query['limit']) ? max(1, min(100, (int)$query['limit'])) : 50;
    $offset = isset($query['offset']) && is_numeric($query['offset']) ? max(0, (int)$query['offset']) : 0;
    $levelFilter = isset($query['parent_level_id']) && is_string($query['parent_level_id']) && trim($query['parent_level_id']) !== '' && strtolower(trim($query['parent_level_id'])) !== 'all'
        ? narrrfs_owner_world_normalize_level_id($query['parent_level_id'])
        : null;

    $sumStmt = $db->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END), 0) AS published
         FROM tbl_threejs_world_blueprints'
    );
    $sumRow = narrrfs_owner_world_fetch_one($sumStmt) ?? ['total' => 0, 'published' => 0];
    $sumStmt->close();

    $sql = 'SELECT row_id, blueprint_id, parent_level_id, display_title, schema_version, blueprint_json,
                   enemy_standard_count, enemy_premium_count, glyph_count, is_published, sort_order,
                   created_by, updated_by, created_at, updated_at
            FROM tbl_threejs_world_blueprints';
    if ($levelFilter !== null) {
        $sql .= ' WHERE parent_level_id = :level_id';
    }
    $sql .= ' ORDER BY parent_level_id ASC, sort_order ASC, row_id ASC LIMIT :limit OFFSET :offset';

    $stmt = $db->prepare($sql);
    if ($levelFilter !== null) {
        $stmt->bindValue(':level_id', $levelFilter, SQLITE3_TEXT);
    }
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);

    $res = $stmt->execute();
    $items = [];
    while (is_array($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $items[] = narrrfs_owner_world_public_item($row);
    }
    $res->finalize();
    $stmt->close();

    $total = (int)$sumRow['total'];
    $published = (int)$sumRow['published'];
    return [
        'migration_ready' => true,
        'summary' => [
            'total' => $total,
            'published' => $published,
            'drafts' => max(0, $total - $published),
        ],
        'items' => $items,
    ];
}

/** Public 3D game read-only feed returning ONLY is_published = 1 blueprints. */
function narrrfs_public_world_published_list(SQLite3 $db, ?string $rawLevelId = null): array
{
    if (!narrrfs_owner_world_table_exists($db)) {
        return ['blueprints' => []];
    }

    $levelId = null;
    if ($rawLevelId !== null && trim($rawLevelId) !== '') {
        $levelId = narrrfs_owner_world_normalize_level_id($rawLevelId);
    }

    $sql = 'SELECT blueprint_json
            FROM tbl_threejs_world_blueprints
            WHERE is_published = 1';
    if ($levelId !== null) {
        $sql .= ' AND parent_level_id = :level_id';
    }
    $sql .= ' ORDER BY sort_order ASC, row_id ASC LIMIT 25';

    $stmt = $db->prepare($sql);
    if ($levelId !== null) {
        $stmt->bindValue(':level_id', $levelId, SQLITE3_TEXT);
    }
    $res = $stmt->execute();
    $blueprints = [];
    while (is_array($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $decoded = json_decode((string)$row['blueprint_json'], true);
        if (is_array($decoded) && ($decoded['schemaVersion'] ?? null) === NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION) {
            $blueprints[] = $decoded;
        }
    }
    $res->finalize();
    $stmt->close();

    return ['blueprints' => $blueprints];
}

/** Create or update a 3D World Blueprint atomically inside BEGIN IMMEDIATE. */
function narrrfs_owner_world_save(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_world_actor($actor);
    $allowedKeys = ['row_id', 'expected_fingerprint', 'blueprint', 'is_published', 'sort_order', 'idempotency_key'];
    foreach (array_keys($input) as $k) {
        if (!in_array((string)$k, $allowedKeys, true)) {
            throw new OwnerWorldBlueprintException(400, 'unexpected_field');
        }
    }

    $idempotencyKey = narrrfs_owner_world_idempotency($input);
    $rowIdRaw = $input['row_id'] ?? null;
    $isUpdate = $rowIdRaw !== null;
    $rowId = 0;
    $expectedFingerprint = '';
    if ($isUpdate) {
        if (!is_int($rowIdRaw) || $rowIdRaw <= 0) {
            throw new OwnerWorldBlueprintException(400, 'invalid_row_id');
        }
        $rowId = $rowIdRaw;
        $fp = $input['expected_fingerprint'] ?? null;
        if (!is_string($fp) || !preg_match('/^[a-f0-9]{64}$/D', $fp)) {
            throw new OwnerWorldBlueprintException(400, 'invalid_expected_fingerprint');
        }
        $expectedFingerprint = $fp;
    }

    $validated = narrrfs_owner_world_validate_blueprint($input['blueprint'] ?? null);
    $bp = $validated['blueprint'];
    $bpJson = $validated['json'];
    $isPublished = array_key_exists('is_published', $input)
        ? narrrfs_owner_world_binary($input['is_published'], 'is_published')
        : 0;
    $sortOrder = $input['sort_order'] ?? 0;
    if (!is_int($sortOrder) || $sortOrder < -10000 || $sortOrder > 100000) {
        throw new OwnerWorldBlueprintException(400, 'invalid_sort_order');
    }

    $semantic = [
        'op' => $isUpdate ? 'update' : 'create',
        'row_id' => $rowId,
        'expected_fingerprint' => $expectedFingerprint,
        'blueprint_hash' => hash('sha256', $bpJson),
        'is_published' => $isPublished,
        'sort_order' => $sortOrder,
    ];
    ksort($semantic);
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    $keyHash = hash('sha256', $actor . "\nsave\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerWorldBlueprintException(503, 'database_busy');
            }
            throw $e;
        }

        if (!narrrfs_owner_world_table_exists($db)) {
            throw new OwnerWorldBlueprintException(503, 'world_blueprints_migration_pending');
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, r.audit_id, r.row_id, r.expires_at, a.action
             FROM tbl_owner_world_blueprints_receipts r
             JOIN tbl_owner_world_blueprints_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_world_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerWorldBlueprintException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerWorldBlueprintException(409, 'idempotency_key_reused');
            }
            $existing = narrrfs_owner_world_fetch_row($db, (int)$receipt['row_id']);
            if ($existing === null) {
                throw new RuntimeException('Blueprint receipt target missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => (string)$receipt['action'],
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_world_public_item($existing),
            ];
        }

        $beforeJson = '{}';
        $actionLabel = 'created';
        if ($isUpdate) {
            $before = narrrfs_owner_world_fetch_row($db, $rowId);
            if ($before === null) {
                throw new OwnerWorldBlueprintException(404, 'blueprint_not_found');
            }
            $currentPublic = narrrfs_owner_world_public_item($before);
            if (!hash_equals($currentPublic['edit_fingerprint'], $expectedFingerprint)) {
                throw new OwnerWorldBlueprintException(409, 'version_conflict');
            }
            if ((string)$before['blueprint_id'] !== (string)$bp['id']) {
                throw new OwnerWorldBlueprintException(409, 'blueprint_id_immutable');
            }
            $beforeJson = json_encode($currentPublic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $uStmt = $db->prepare(
                'UPDATE tbl_threejs_world_blueprints
                 SET parent_level_id = :level_id,
                     display_title = :title,
                     blueprint_json = :bp_json,
                     enemy_standard_count = :std_cnt,
                     enemy_premium_count = :prem_cnt,
                     glyph_count = :glyph_cnt,
                     is_published = :is_pub,
                     sort_order = :sort_order,
                     updated_by = :actor,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE row_id = :row_id'
            );
            $uStmt->bindValue(':level_id', (string)$bp['parentLevelId'], SQLITE3_TEXT);
            $uStmt->bindValue(':title', (string)$bp['title'], SQLITE3_TEXT);
            $uStmt->bindValue(':bp_json', $bpJson, SQLITE3_TEXT);
            $uStmt->bindValue(':std_cnt', $validated['standard_count'], SQLITE3_INTEGER);
            $uStmt->bindValue(':prem_cnt', $validated['premium_count'], SQLITE3_INTEGER);
            $uStmt->bindValue(':glyph_cnt', $validated['glyph_count'], SQLITE3_INTEGER);
            $uStmt->bindValue(':is_pub', $isPublished, SQLITE3_INTEGER);
            $uStmt->bindValue(':sort_order', $sortOrder, SQLITE3_INTEGER);
            $uStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
            $uStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
            $uStmt->execute()->finalize();
            $uStmt->close();
            if ($db->changes() !== 1) {
                throw new RuntimeException('Atomic blueprint update row count mismatch.');
            }
            $actionLabel = 'updated';
        } else {
            // In-lock uniqueness recheck
            $dupStmt = $db->prepare('SELECT row_id FROM tbl_threejs_world_blueprints WHERE blueprint_id = :bp_id LIMIT 1');
            $dupStmt->bindValue(':bp_id', (string)$bp['id'], SQLITE3_TEXT);
            $dup = narrrfs_owner_world_fetch_one($dupStmt);
            $dupStmt->close();
            if ($dup !== null) {
                throw new OwnerWorldBlueprintException(409, 'duplicate_blueprint_id');
            }

            $iStmt = $db->prepare(
                'INSERT INTO tbl_threejs_world_blueprints
                    (blueprint_id, parent_level_id, display_title, schema_version, blueprint_json,
                     enemy_standard_count, enemy_premium_count, glyph_count, is_published, sort_order,
                     created_by, updated_by)
                 VALUES
                    (:bp_id, :level_id, :title, :schema_ver, :bp_json,
                     :std_cnt, :prem_cnt, :glyph_cnt, :is_pub, :sort_order,
                     :actor, :actor)'
            );
            $iStmt->bindValue(':bp_id', (string)$bp['id'], SQLITE3_TEXT);
            $iStmt->bindValue(':level_id', (string)$bp['parentLevelId'], SQLITE3_TEXT);
            $iStmt->bindValue(':title', (string)$bp['title'], SQLITE3_TEXT);
            $iStmt->bindValue(':schema_ver', NARRRFS_WORLD_BLUEPRINT_SCHEMA_VERSION, SQLITE3_TEXT);
            $iStmt->bindValue(':bp_json', $bpJson, SQLITE3_TEXT);
            $iStmt->bindValue(':std_cnt', $validated['standard_count'], SQLITE3_INTEGER);
            $iStmt->bindValue(':prem_cnt', $validated['premium_count'], SQLITE3_INTEGER);
            $iStmt->bindValue(':glyph_cnt', $validated['glyph_count'], SQLITE3_INTEGER);
            $iStmt->bindValue(':is_pub', $isPublished, SQLITE3_INTEGER);
            $iStmt->bindValue(':sort_order', $sortOrder, SQLITE3_INTEGER);
            $iStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
            $iStmt->execute()->finalize();
            $iStmt->close();
            if ($db->changes() !== 1) {
                throw new RuntimeException('Atomic blueprint insert row count mismatch.');
            }
            $rowId = (int)$db->lastInsertRowID();
        }

        $afterRow = narrrfs_owner_world_fetch_row($db, $rowId);
        if ($afterRow === null) {
            throw new RuntimeException('Saved blueprint row missing.');
        }
        $afterPublic = narrrfs_owner_world_public_item($afterRow);
        $afterJson = json_encode($afterPublic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $aStmt = $db->prepare(
            'INSERT INTO tbl_owner_world_blueprints_audit
                (actor_subject, row_id, blueprint_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :row_id, :bp_id, :action, :before_json, :after_json, :req_hash)'
        );
        $aStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $aStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
        $aStmt->bindValue(':bp_id', (string)$bp['id'], SQLITE3_TEXT);
        $aStmt->bindValue(':action', $actionLabel, SQLITE3_TEXT);
        $aStmt->bindValue(':before_json', $beforeJson, SQLITE3_TEXT);
        $aStmt->bindValue(':after_json', $afterJson, SQLITE3_TEXT);
        $aStmt->bindValue(':req_hash', $requestHash, SQLITE3_TEXT);
        $aStmt->execute()->finalize();
        $aStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expiresAt = gmdate('Y-m-d H:i:s', time() + NARRRFS_WORLD_BLUEPRINT_RECEIPT_TTL_SECONDS);
        $recStmt = $db->prepare(
            'INSERT INTO tbl_owner_world_blueprints_receipts
                (actor_subject, idempotency_key_hash, request_hash, audit_id, row_id, expires_at)
             VALUES (:actor, :key, :req_hash, :audit_id, :row_id, :expires_at)'
        );
        $recStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $recStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $recStmt->bindValue(':req_hash', $requestHash, SQLITE3_TEXT);
        $recStmt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $recStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
        $recStmt->bindValue(':expires_at', $expiresAt, SQLITE3_TEXT);
        $recStmt->execute()->finalize();
        $recStmt->close();

        $db->exec('COMMIT');
        $open = false;

        return [
            'replayed' => false,
            'action' => $actionLabel,
            'audit_id' => $auditId,
            'item' => $afterPublic,
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
            }
        }
        throw $e;
    }
}

/** Publish or unpublish an existing World Blueprint atomically inside BEGIN IMMEDIATE. */
function narrrfs_owner_world_toggle(SQLite3 $db, array $input, string $actor): array
{
    $actor = narrrfs_owner_world_actor($actor);
    $allowedKeys = ['row_id', 'expected_fingerprint', 'is_published', 'idempotency_key'];
    foreach (array_keys($input) as $k) {
        if (!in_array((string)$k, $allowedKeys, true)) {
            throw new OwnerWorldBlueprintException(400, 'unexpected_field');
        }
    }

    $idempotencyKey = narrrfs_owner_world_idempotency($input);
    $rowId = $input['row_id'] ?? null;
    if (!is_int($rowId) || $rowId <= 0) {
        throw new OwnerWorldBlueprintException(400, 'invalid_row_id');
    }
    $expectedFingerprint = $input['expected_fingerprint'] ?? null;
    if (!is_string($expectedFingerprint) || !preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint)) {
        throw new OwnerWorldBlueprintException(400, 'invalid_expected_fingerprint');
    }
    $isPublished = narrrfs_owner_world_binary($input['is_published'] ?? null, 'is_published');

    $semantic = [
        'op' => 'toggle',
        'row_id' => $rowId,
        'expected_fingerprint' => $expectedFingerprint,
        'is_published' => $isPublished,
    ];
    ksort($semantic);
    $requestHash = hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    $keyHash = hash('sha256', $actor . "\ntoggle\n" . $idempotencyKey);

    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $open = false;
    try {
        try {
            $db->exec('BEGIN IMMEDIATE');
            $open = true;
        } catch (Throwable $e) {
            if (in_array($db->lastErrorCode() & 255, [5, 6], true)) {
                throw new OwnerWorldBlueprintException(503, 'database_busy');
            }
            throw $e;
        }

        if (!narrrfs_owner_world_table_exists($db)) {
            throw new OwnerWorldBlueprintException(503, 'world_blueprints_migration_pending');
        }

        $rStmt = $db->prepare(
            'SELECT r.request_hash, r.audit_id, r.row_id, r.expires_at, a.action
             FROM tbl_owner_world_blueprints_receipts r
             JOIN tbl_owner_world_blueprints_audit a ON a.audit_id = r.audit_id
             WHERE r.actor_subject = :actor AND r.idempotency_key_hash = :key LIMIT 1'
        );
        $rStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $rStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $receipt = narrrfs_owner_world_fetch_one($rStmt);
        $rStmt->close();

        if ($receipt !== null) {
            $expiry = strtotime((string)$receipt['expires_at'] . ' UTC');
            if ($expiry === false || $expiry <= time()) {
                throw new OwnerWorldBlueprintException(409, 'idempotency_key_expired');
            }
            if (!hash_equals((string)$receipt['request_hash'], $requestHash)) {
                throw new OwnerWorldBlueprintException(409, 'idempotency_key_reused');
            }
            $existing = narrrfs_owner_world_fetch_row($db, (int)$receipt['row_id']);
            if ($existing === null) {
                throw new RuntimeException('Blueprint receipt target missing.');
            }
            $db->exec('COMMIT');
            $open = false;
            return [
                'replayed' => true,
                'action' => (string)$receipt['action'],
                'audit_id' => (int)$receipt['audit_id'],
                'item' => narrrfs_owner_world_public_item($existing),
            ];
        }

        $before = narrrfs_owner_world_fetch_row($db, $rowId);
        if ($before === null) {
            throw new OwnerWorldBlueprintException(404, 'blueprint_not_found');
        }
        $currentPublic = narrrfs_owner_world_public_item($before);
        if (!hash_equals($currentPublic['edit_fingerprint'], $expectedFingerprint)) {
            throw new OwnerWorldBlueprintException(409, 'version_conflict');
        }
        $beforeJson = json_encode($currentPublic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $uStmt = $db->prepare(
            'UPDATE tbl_threejs_world_blueprints
             SET is_published = :is_pub,
                 updated_by = :actor,
                 updated_at = CURRENT_TIMESTAMP
             WHERE row_id = :row_id'
        );
        $uStmt->bindValue(':is_pub', $isPublished, SQLITE3_INTEGER);
        $uStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $uStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
        $uStmt->execute()->finalize();
        $uStmt->close();
        if ($db->changes() !== 1) {
            throw new RuntimeException('Atomic blueprint toggle row count mismatch.');
        }

        $afterRow = narrrfs_owner_world_fetch_row($db, $rowId);
        if ($afterRow === null) {
            throw new RuntimeException('Toggled blueprint row missing.');
        }
        $afterPublic = narrrfs_owner_world_public_item($afterRow);
        $afterJson = json_encode($afterPublic, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $actionLabel = $isPublished === 1 ? 'published' : 'unpublished';

        $aStmt = $db->prepare(
            'INSERT INTO tbl_owner_world_blueprints_audit
                (actor_subject, row_id, blueprint_id, action, before_json, after_json, request_hash)
             VALUES (:actor, :row_id, :bp_id, :action, :before_json, :after_json, :req_hash)'
        );
        $aStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $aStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
        $aStmt->bindValue(':bp_id', (string)$afterRow['blueprint_id'], SQLITE3_TEXT);
        $aStmt->bindValue(':action', $actionLabel, SQLITE3_TEXT);
        $aStmt->bindValue(':before_json', $beforeJson, SQLITE3_TEXT);
        $aStmt->bindValue(':after_json', $afterJson, SQLITE3_TEXT);
        $aStmt->bindValue(':req_hash', $requestHash, SQLITE3_TEXT);
        $aStmt->execute()->finalize();
        $aStmt->close();
        $auditId = (int)$db->lastInsertRowID();

        $expiresAt = gmdate('Y-m-d H:i:s', time() + NARRRFS_WORLD_BLUEPRINT_RECEIPT_TTL_SECONDS);
        $recStmt = $db->prepare(
            'INSERT INTO tbl_owner_world_blueprints_receipts
                (actor_subject, idempotency_key_hash, request_hash, audit_id, row_id, expires_at)
             VALUES (:actor, :key, :req_hash, :audit_id, :row_id, :expires_at)'
        );
        $recStmt->bindValue(':actor', $actor, SQLITE3_TEXT);
        $recStmt->bindValue(':key', $keyHash, SQLITE3_TEXT);
        $recStmt->bindValue(':req_hash', $requestHash, SQLITE3_TEXT);
        $recStmt->bindValue(':audit_id', $auditId, SQLITE3_INTEGER);
        $recStmt->bindValue(':row_id', $rowId, SQLITE3_INTEGER);
        $recStmt->bindValue(':expires_at', $expiresAt, SQLITE3_TEXT);
        $recStmt->execute()->finalize();
        $recStmt->close();

        $db->exec('COMMIT');
        $open = false;

        return [
            'replayed' => false,
            'action' => $actionLabel,
            'audit_id' => $auditId,
            'item' => $afterPublic,
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                $db->exec('ROLLBACK');
            } catch (Throwable) {
            }
        }
        throw $e;
    }
}
