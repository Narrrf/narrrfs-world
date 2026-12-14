<?php
declare(strict_types=1);

/**
 * Calibrate all 47 Mouse Missions backgrounds across Bands 1-6 with
 * Pinky & Brain Cheeseverse lore, 3D GLB props (Spiders, Spider Eggs,
 * Zombies, Dragons, Glyphs, Secret Shelves, Movable Blocks), and
 * tough Weapons/Education progression gates.
 *
 * Usage:
 *   php scripts/calibrate-mouse-missions-47.php <sandbox-sqlite-path> [--dry-run]
 */

// Calibration is an explicit local operator action, never an HTTP endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../api/lib/mouse-missions-v1.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php scripts/calibrate-mouse-missions-47.php <sandbox-sqlite-path> [--dry-run]\n");
    exit(1);
}

// Local sandbox only. Never let a calibration overwrite a normal/live DB.
// A local dry run is also restricted so no production data is read accidentally.
if (PHP_OS_FAMILY !== 'Windows') { fwrite(STDERR, "Sandbox calibration requires Windows.\n"); exit(1); }
$dbPath = realpath($argv[1]);
$root = realpath(dirname(__DIR__));
if (!$dbPath || !$root || str_starts_with(strtolower(str_replace('\\','/',$dbPath)), strtolower(str_replace('\\','/',$root)).'/') || str_starts_with(strtolower(str_replace('\\','/',$dbPath)), 'c:/xampp-server/htdocs/narrrfs-world/')) {
    fwrite(STDERR, "Sandbox database must exist outside the application tree.\n"); exit(1);
}
$dryRun = in_array('--dry-run', $argv, true);
if (!is_file($dbPath)) {
    fwrite(STDERR, "Database not found: {$dbPath}\n");
    exit(1);
}

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$presets = mm_band_presets();

/**
 * Band & lore catalog for all 47 Genesis backgrounds (Chapters 1-6).
 * Blends Narrrf's Genesis Lab Cheese Lore + Pinky & Brain mastermind schemes +
 * exact 3D Cheese Temple riddles (Glyphs, Slevers, Push-Blocks, Cheese Platforms, Bear Traps)
 * and real 3D game monsters (Alien Spiders, Spider Eggs, GreenBlob/PinkBlob, Mushnub,
 * Mushroom King, Orc/Orc Skull, Blue Demon, Dino, Ninja, Yeti, Cactoro, Goleling,
 * the 4 Shot-Level Corner Bosses: Cheese Destroyer, Cheese Emperor, Cheese God Cake, Cheese King,
 * and the Level 6 Apex Phoenix).
 * Counts: Ch 1 (8), Ch 2 (9), Ch 3 (9), Ch 4 (8), Ch 5 (7), Ch 6 (6) = 47.
 */
$catalog = [
    // Chapter 1 — First Expeditions (8 worlds: Pinky & Brain beginner Lab leaks, Blobs, Spider Eggs, Bear Traps, first Slevers & Blocks)
    'Cheese Cartoon' => [1, 'Inkblot Cheddar Alley', 'Brain’s chalked Lab blueprint begins here! Pull the painted bookcase slever and shove a cartoon cheese-block onto the floor plate before Pinky wakes the Spider Eggs.', [
        ['Hatching Ink-Spider Eggs', 'ambush', 175, 22, 6, 'Pulsing ink-stained Spider Eggs crack open behind a sliding secret shelf.', 'Quick Temple footwork stomps the clutch before the spiderlings spread.', 'Tiny ink-spiders swarm out and chase Pinky and the crew onto the sidewalk.'],
        ['Bouncing GreenBlob & PinkBlob', 'enrage', 225, 26, 8, 'A twin pair of Lab-mutated GreenBlob and PinkBlob oozes guard the Sketchbook Cheddar Core.', 'Your mice shove the push-block onto the Cheese Platform switch and nab the cheddar!', 'Sticky cartoon blobs bounce the squad right back through the cellar hatch.'],
    ]],
    'Golf Course' => [1, 'The Eighteen-Hole Gruyere', 'Hole 9 hides a push-block tee marker! Drop into Narrrf’s caddie dungeon, dodge open Bear Traps in the rough, and align the golf-ball glyph door.', [
        ['Bunker Spider Egg Clutch', 'ambush', 180, 23, 7, 'Silken Spider Eggs pulse beside rusted Bear Traps in the 9th-hole sand tunnel.', 'Nimble hops clear the traps, smash the eggs, and click the block switch.', 'Webbing and sand traps tangle the crew short of the green.'],
        ['Fairway Frog & Cactoro Guard', 'guard', 235, 25, 10, 'A towering Lab Frog and thorny Cactoro block the glowing Gruyere Glyph Vault.', 'Flanking around the flagstick slever pops the vault wide open.', 'A heavy tongue-lash drives the squad straight into the water hazard.'],
    ]],
    'Beach' => [1, 'Sunbleached Shell Cove', 'Brain traced a leaked Lab serum barrel to this smuggler sea-cave—stand on three glowing Cheese Platforms and pull the driftwood slever before high tide!', [
        ['Driftwood Spider Eggs', 'ambush', 185, 24, 7, 'Barnacle-crusted Spider Eggs quiver above the first tide-pool glyph plate.', 'Your mice clear the nest and lock all three shell glyphs in sequence.', 'Hatching shore-spiders drive the scouts back into the surf.'],
        ['Tidepool Glub & Fish Brute', 'enrage', 245, 27, 9, 'A furious winged Glub and armored Lab Fish guard the Brine-Aged Cheddar Cask.', 'Coordinated strikes topple the guardians and roll the cheese barrel home.', 'Crashing waves and tail-slaps scatter the crew across the dunes.'],
    ]],
    'Retro Miami Backyard' => [1, 'Neon Flamingo Patio', '“Narf, pretty lights!” Twist the neon flamingo slever to swing open a poolside hatch, slide patio blocks over the drain, and raid Narrrf’s Neon Fondue Cooler.', [
        ['Poolside Alien Spider Scout', 'guard', 190, 23, 9, 'A neon-striped Alien Spider weaves glowing webs across the secret cellar stairs.', 'Your crew severs the anchor silk and clicks the patio slever clean.', 'Sticky synth-webs herd the squad back onto the diving board.'],
        ['Synthwave PinkBlob Bouncer', 'enrage', 250, 28, 9, 'An oversized PinkBlob pulses to the bass beside the Neon Fondue chest.', 'Dropping a heavy patio block onto the pressure plate locks the blob out!', 'Elastic body-slams bounce the mice right over the backyard hedge.'],
    ]],
    'Poker Lounge' => [1, 'Velvet Felt Backtable', 'Pinky swore the fake cigar-shelf slever behind the bar opens Brain’s shortcut to the Syndicate’s Golden Cheddar Chip Safe—if you solve the four-suit glyph riddle.', [
        ['Four-Suit Glyph Lock', 'tactical', 195, 24, 8, 'Rotating spade-and-cheddar glyphs fire razor cards down the hidden hallway.', 'Reading the Temple glyph order disarms the card launcher cleanly.', 'Rigged trap cards flip the floor tiles and stall the heist.'],
        ['Velvet-Web Spider & Wizard Blob', 'guard', 255, 28, 11, 'A bloated Velvet Spider and top-hat Wizard Blob guard the Cheddar Chip Vault.', 'A clean flank clears the silk and pops the golden chip lock.', 'Thick webbing seals the backroom shelf before the safe opens.'],
    ]],
    'Club' => [1, 'Bassline Velvet Rope', 'Subwoofer bass rattles a loose push-block behind the DJ booth! Slide it onto the neon Cheese Platform to enter the sub-basement Lab Elixir stash.', [
        ['Subwoofer Cave Spider', 'guard', 200, 25, 10, 'A bass-plated Spider guards the speaker crawlspace and its glowing slever.', 'Your mice duck the shockwave, pull the slever, and open the drop-chute.', 'Booming bass tosses the squad back onto the velvet rope.'],
        ['Glowstick GreenSpikyBlob', 'ambush', 255, 29, 8, 'A neon GreenSpikyBlob drops from the lighting rig onto the VIP cheese crate!', 'Quick parries pop its spikes and secure the aged club cheddar.', 'Spiky rebounds corner the crew by the coat check.'],
    ]],
    'Music Lab' => [1, 'Resonance Sound Vault', 'Step across Dr. Narrrf’s acoustic Cheese Platforms on beat and pull the brass metronome slever to unseal the underground Harmonic Gruyere Vault.', [
        ['Acoustic Glyph Goleling', 'tactical', 195, 24, 9, 'A hovering Goleling hums off-beat frequencies over the glowing floor glyphs.', 'Counting Brain’s exact tempo locks every glyph tile green.', 'Sonic ripples knock the crew off the rhythm plates.'],
        ['Amp-Cave Spider & Armabee', 'enrage', 260, 30, 10, 'A screeching Spider and buzzing Armabee nest inside the giant woofer vault.', 'Dampening the main slever silences the hive and wins the Harmonic Gruyere!', 'Overdriven feedback blasts the scouts up the rehearsal stairs.'],
    ]],
    'Racetrack' => [1, 'Checkered Pitlane', 'Shove spare tire push-blocks onto the pit-scale plates to lower a secret hydraulic lift into Narrrf’s Nitro-Cheese Fuel Tunnel!', [
        ['Pit-Tunnel Spider Eggs', 'ambush', 205, 26, 8, 'Oil-slick Spider Eggs cling above a row of hidden pitlane Bear Traps.', 'Fast reflexes snap the traps shut and torch the egg clutch first.', 'Slick oil and spider silk spin the vanguard off course.'],
        ['Turbo Monkroose Mechanic', 'enrage', 265, 31, 10, 'A wrench-swinging Lab Monkroose guards the Nitro-Cheddar Fuel Drum.', 'Pinning it with a heavy tire block unlocks the championship fuel stash.', 'Flying lug-nuts force a pitlane retreat before the checkered flag.'],
    ]],

    // Chapter 2 — Trailblazers (9 worlds: 5-Tower climbs, block & slever riddles, Orcs, Dinos, Mushnubs, Spiders & first Dragon wyrmlings)
    'Dark Forest' => [2, 'The Whispering Rindwood', 'Brain’s compass points to a hollow oak glyph stone! Climb the mossy tower blocks, pull the root slever, and raid the Moon-Rind Cheese Hollow.', [
        ['Rindwood Spider Egg Nest', 'ambush', 210, 23, 12, 'Dozens of glowing Spider Eggs pulse around hidden forest Bear Traps.', 'Fitness-trained mice vault the traps and smash the clutch clean.', 'Forest spiderlings swarm the trail back to the clearing.'],
        ['Hollow-Oak Orc & Mushnub', 'guard', 255, 26, 15, 'A club-wielding Lab Orc and spore-puffing Mushnub block the secret shelf.', 'Flanking from the upper root block claims the aged Rindwood Wheels!', 'Heavy oak swings drive the scouts out into the mist.'],
    ]],
    'Jungle' => [2, 'Canopy Vine Spire', 'Climb five vine-wrapped Temple tower blocks, pull the golden idol slever, and drop a stone push-block onto the crypt seal to claim the Jungle Curd Relic.', [
        ['Canopy Alien Spider & Frog', 'ambush', 215, 24, 12, 'Venomous Spiders and a giant Jungle Frog ambush the upper glyph bridge.', 'High Fitness leaps dodge the tongue-snare and clear the bridge.', 'Sticky silk and slick vines drop the vanguard to the riverbank.'],
        ['Ruins Dino & Tribal Guard', 'enrage', 265, 27, 14, 'A armored Lab Dino and masked Tribal warrior defend the Golden Curd Idol.', 'Sliding the altar block onto its glyph socket cages the Dino mid-charge!', 'Tail-sweeps knock the expedition off the waterfall steps.'],
    ]],
    'Desert' => [2, 'Sunken Dune Cistern', 'Push three sandstone blocks onto glowing sun-glyphs before sand fills the chamber, then pull the pharaoh slever to tap Narrrf’s Spiced Gouda Cistern.', [
        ['Sand-Silk Spider Eggs & Cactoro', 'ambush', 220, 24, 13, 'A giant Cactoro hurls needles beside a secret shelf packed with Spider Eggs.', 'Crisp footwork clears the eggs and seats the third sandstone block.', 'Swirling sand and Cactoro spines blind the forward scouts.'],
        ['Dune-Scale Dragon Wyrmling', 'guard', 270, 27, 16, 'A young Flying Dragon coils over the buried Spiced Gouda Vault.', 'Sustained strikes crack its sun-baked scales and claim the vault.', 'Scorching gusts bury the slever beneath drifting dunes.'],
    ]],
    'Philadelphia Skyline' => [2, 'Bell-Tower Rooftops', 'Scale the cracked belfry tower blocks just like Temple Level 1, align the brass Liberty glyph, and recover Dr. Narrrf’s airlifted Cream-Cheese Crate!', [
        ['Belfry Web-Spider & Birb Pack', 'ambush', 215, 23, 13, 'Rappelling rooftop Spiders and dive-bombing Lab Birbs guard the rafters.', 'Steady climbing grip holds the ledge and clears the belfry.', 'Gale winds and silk knock the crew down two flights of stairs.'],
        ['Clockwork Gargoyle Goleling', 'guard', 265, 27, 16, 'An evolved stone Goleling perches atop the secret attic slever chest.', 'Flanking along the iron bell-beam shatters its rune core.', 'Sweeping stone wings force a zip-line retreat to street level.'],
    ]],
    'Stadium' => [2, 'Floodlight Arena Bowl', 'Under the 50-yard turf hides Brain’s secret training vault! Shove heavy iron weight-blocks onto Cheese Platforms and pull the scoreboard slever for the Trophy Wheel.', [
        ['Tunnel Orc & Alpaking Linebackers', 'guard', 225, 24, 15, 'Armored Lab Orcs and a charging Alpaking block the subterranean locker hall.', 'Quick jukes break their tackle and lock the iron weight-block in place.', 'Heavy shoulder charges pin the crew at the ten-yard line.'],
        ['Jumbotron Glyph Hywirl Swarm', 'tactical', 260, 26, 14, 'Spinning Flying Hywirls flash blinding stadium glyphs across the vault gate.', 'Pulling the master floodlight slever drops the barrier and wins the Trophy Cheese!', 'Strobe-glyphs scramble Pinky’s map and stall the drive.'],
    ]],
    'Underground Club' => [2, 'Subterranean Cheese Cellar', 'Rotate the vintage wine-rack slever to drop into Narrrf’s secret aging catacombs—where glowing glyph barrels hide the Midnight Reserve Brie!', [
        ['Cellar Spider Clutch & GreenBlob', 'ambush', 225, 25, 13, 'Spider Eggs and an acidic GreenBlob ooze across the cellar push-blocks.', 'Athletic vaults clear the slime and seat the keystone block.', 'Sticky silk and slime glue the crew to the barrel wall.'],
        ['Catacomb Orc Skull Bouncer', 'enrage', 275, 28, 15, 'A roaring Orc Skull brute swings an iron cask-hammer before the Brie Vault.', 'Outlasting his late-round rage pops the secret wheel rack wide open!', 'Crushing hammer arcs force the mice back up the spiral stair.'],
    ]],
    'Boxing Ring' => [2, 'Championship Canvas', 'Unlatch the corner turnbuckle slever to drop beneath the ring! Push stone weight-blocks onto floor glyphs to challenge for the Golden Rind Belt.', [
        ['Corner-Post Ninja & Monkroose', 'guard', 230, 25, 16, 'A lightning-fast Lab Ninja and brawling Monkroose guard the under-ring stair.', 'Body-shot combos break their guard and clear the glyph switch.', 'Counter-hooks send the squad bouncing off the ropes.'],
        ['Heavyweight Orc Champ', 'enrage', 280, 29, 15, 'The reigning underground Orc Champion charges out defending the Golden Rind Belt.', 'Surviving the championship flurry claims the belt and the cheddar purse!', 'A haymaker rings the bell early and forces a corner towel.'],
    ]],
    'Golden River Casino' => [2, 'Paddlewheel Vault Deck', 'Spin three roulette glyph wheels below the waterline and pull the captain’s brass slever to drain the flooded Gold-Rind River Safe!', [
        ['Roulette Glyph Squidle Trap', 'tactical', 225, 25, 14, 'Tentacled Flying Squidles spin rigged ivory glyphs across the bilge hatch.', 'Timing the wheel locks all three cheddar runes into alignment.', 'Spinning ricochets push the scouts behind the paddle gears.'],
        ['Bilge Alien Spider Matron', 'enrage', 280, 28, 16, 'A giant river-dwelling Alien Spider guards her Egg sac inside the gold safe.', 'Focused strikes clear the nest and haul out the Gold-Rind Bullion!', 'Webbing and floodwater flush the crew back topside.'],
    ]],
    'Easter Island' => [2, 'Basalt Moai Ridge', 'Hoist a fallen Moai eye-block into its volcanic glyph socket and pull the obsidian slever shelf to unseal Brain’s Smoked Lava-Gouda Chamber.', [
        ['Obsidian Spider Eggs & Tribal', 'ambush', 230, 25, 14, 'Heat-hardened Spider Eggs and a spear-wielding Tribal scout guard the fissure.', 'Fast dodges shatter the eggs and slide the Moai block home.', 'Volcanic ash and webbing stall the climb up the ridge.'],
        ['Magma-Vent Dragon', 'guard', 285, 29, 17, 'A stone-scaled Lab Dragon awakens behind the sliding basalt shelf.', 'Cracking its chest scales wins the Smoked Lava-Gouda Core!', 'Molten breath seals the stone shelf until your next run.'],
    ]],

    // Chapter 3 — Veterans (9 worlds: Level 4 Shot-Arena Weapons & SF13 firepower mandatory; Heralds of the 4 Corner Cheese Bosses + 10% Defeat Hazard!)
    'Ancient City' => [3, 'The Vaults of Crumbledor', 'Brain’s grand archaeological heist! Counterweight marble flood-blocks, solve aqueduct glyphs, and face an idol of the Cheese Emperor (“The throne of cheese awaits the worthy”).', [
        ['Bronze Orc Skull Phalanx', 'guard', 280, 24, 24, 'Shield-locked Orc Skulls march across the sunken Cheese Platform bridge.', 'Trained Weapons and SF13 blasts punch straight through their bronze shields!', 'Without Weapons training, shots ricochet off their ancient plating.'],
        ['Catacomb Alien Spider Nest', 'ambush', 300, 26, 20, 'Giant Catacomb Spiders drop from ceiling Egg clusters around the glyph lever.', 'Your veterans torch the webbing and pull the marble slever.', 'Venomous fangs and silk scatter the squad into the canal.'],
        ['Avatar of the Cheese Emperor', 'enrage', 340, 29, 26, 'A towering corner statue of the Cheese Emperor animates: “Are you worthy of the Crumbledor Wheel?”', 'Focused steel and squad grit shatter its gilded armor and claim the treasury!', 'Its imperial shockwave collapses the aqueduct exit.'],
    ]],
    'Ancient Greece' => [3, 'Acropolis Marble Trial', 'Rotate Apollo sun-glyph pillars, shove marble plinth blocks onto Temple switches, and battle past Blue Demons to claim the Ambrosia Feta Core.', [
        ['Marble Pillar Blue Demon', 'guard', 285, 25, 25, 'A horned Blue Demon locks iron shields before the secret Olympiad shelf.', 'Armor-piercing Weapons split its guard and expose the slever.', 'Heavy glaive sweeps knock under-armed mice down the marble steps.'],
        ['Arachne Spider Brood & Dragon', 'ambush', 310, 27, 21, 'Marble Egg urns burst with Spiders as a Flying Dragon circles the altar.', 'Disciplined volleys drop the Dragon and secure the Ambrosia Feta!', 'Aerial fire and silk overwhelm the vanguard at the colonnade.'],
    ]],
    'Backroom Mafia Casino' => [3, 'Syndicate Ledger Room', 'Pull the fake ledger slever on the Don’s bookshelf! Down in the vault, an enforcer shrine to the Cheese King demands: “Bow before the crown of cheddar.”', [
        ['Tommy-Gun Ninja & Orc Enforcers', 'ambush', 285, 26, 22, 'Pinstripe Lab Ninjas and Orcs open fire from behind overturned baize tables.', 'Veterans dive behind stone blocks and clear the crossfire with precision shots.', 'Suppressing fire pins Pinky and the crew behind the bar.'],
        ['Herald of the Cheese King', 'guard', 335, 29, 27, 'A crown-crested mechanical guardian booms “Bow before the crown of cheddar!” before the safe.', 'Heavy Weapons crack its royal plating and liberate the Don’s Cheddar Bullion!', 'Gilded shock-pistons slam the vault grate shut.'],
    ]],
    'Battle of the High Seas' => [3, 'Kraken Gale Galleon', 'Roll cannon-ball push-blocks onto cargo Cheese Platforms below decks, pull the helm slever, and rescue Dr. Narrrf’s Aged Admiral Gouda!', [
        ['Barnacle Ghost Skull Crew', 'guard', 290, 25, 24, 'Floating Ghost Skulls and Squidle raiders swarm the splintered gun-deck.', 'Crisp Weapons volleys shatter their coral shields and clear the hatch.', 'Broadside waves sweep under-geared scouts into the bilge.'],
        ['Maelstrom Sea-Dragon', 'enrage', 345, 30, 24, 'A horned Sea-Dragon wraps around the Captain’s Golden Gouda Chest.', 'Concentrated fire severs its grip and hauls the chest aboard!', 'Crushing coils snap the mainmast and force an abandon-ship evac.'],
    ]],
    'Battlefield' => [3, 'Barbed Trench Sector 4', 'Welcome to real Level-4 shooting drills! Shift bunker ammo-blocks, dodge Bear Traps in no-man’s-land, and survive the Cheese Destroyer’s war-shrine.', [
        ['Trench Orc & Armabee Wave', 'ambush', 290, 27, 22, 'Armored Orcs and dive-bombing Evolved Armabees surge across the crater field.', 'Steady SF13 triple-burst fire drops the wave before it reaches your trench.', 'Mortar shockwaves rattle the bunker before counterfire lands.'],
        ['Vanguard of the Cheese Destroyer', 'guard', 350, 29, 28, 'A war-golem echoes the Corner Boss: “The hunt shall consume all... yet you persist!”', 'Armor-piercing Weapons crack its iron rind and secure the Field-Ration Cheddar Core!', 'Relentless flak fire forces a tactical smoke retreat.'],
    ]],
    'Desert Battlefield' => [3, 'Scorched Oasis Redoubt', 'Drag rusted tank-tread blocks onto buried desert glyphs and pull the hatch slever to breach Narrrf’s lost Dune-Fondue Munitions Bunker.', [
        ['Mirage Dino & Cactoro Raiders', 'ambush', 295, 27, 23, 'War-painted Lab Dinos and giant Cactoros charge out of the heat haze.', 'Long-range sniper shots halt the charge short of the bunker door.', 'Charging claws scatter the squad across the scorching ridge.'],
        ['Sand-Spider Broodmother', 'enrage', 355, 30, 26, 'A colossal Alien Spider Broodmother defends glowing Egg sacs atop the Fondue Vault.', 'Surviving her late-battle frenzy purges the nest and claims the serum!', 'Corrosive venom melts the forward barricade.'],
    ]],
    'Prison Cell' => [3, 'Iron-Bar Block Nine', 'Brain got locked up on purpose! Pry loose the cell-wall block, pull the warden’s secret shelf slever, and bust out the confiscated Lab Cheddar Contraband.', [
        ['Riot-Shield Demon Wardens', 'guard', 295, 26, 26, 'Heavy Lab Demons advance down Cellblock 9 behind reinforced riot shields.', 'Flanking Weapons fire knocks the shields wide and clears the catwalk.', 'Shock batons herd an under-armed crew back behind iron bars.'],
        ['Spotlight Glyph Turret', 'tactical', 335, 29, 24, 'Automated yard turrets lock rune-lasers onto every Cheese Platform.', 'Shooting out the master junction slever kills the lights and opens the gate!', 'Searchlights pin the breakout crew in the courtyard.'],
    ]],
    'Snowy Gulag Camp' => [3, 'Frostbite Perimeter', 'Thaw ice-encrusted glyph plates, slide frozen crate-blocks into a windbreak, and wrest the Cryo-Preserved Swiss Core from Lab Yetis!', [
        ['Blizzard Yeti & Spider Pack', 'ambush', 300, 28, 22, 'Towering white Yetis and frost-furred Spiders burst from snowdrift tunnels.', 'Tough Fitness and steady fire hold the perimeter line.', 'Sub-zero slams drive the expedition back to the fence.'],
        ['Permafrost Dragon Evolved', 'guard', 360, 30, 28, 'An ice-armored Evolved Dragon coils atop the sunken Cryo-Cheese Vault.', 'Veterans shatter its glacial plates and airlift the Swiss Core out!', 'Freezing breath seals the bunker hatch in solid ice.'],
    ]],
    'Samurai District' => [3, 'Crimson Lantern Dojo', 'Slide shoji secret shelves in sequence, bow before the dojo glyph altar, and duel elite Lab Ninjas for the Shogun’s Aged Wasabi-Cheddar Blade Vault.', [
        ['Shadow Ninja & Ghost Duelist', 'tactical', 300, 28, 24, 'Twin Lab Ninjas and a spectral Ghost weave mirror-feints across the tatami glyphs.', 'Sharp timing and counter-slashes break their shadow stance.', 'Razor shuriken and smoke bombs cut the raid short.'],
        ['Jade O-Yoroi Dragon', 'guard', 365, 31, 28, 'An armored Jade Dragon guards the pagoda’s subterranean cheese treasury.', 'Relentless Weapons mastery splits its lacquer scales and wins the vault!', 'Sweeping tail blows clear the lantern courtyard.'],
    ]],

    // Chapter 4 — Elite Expeditions (8 worlds: Rogue Lab & Arcane Riddles; Education + Genetic Gear mandatory; Direct Trials of the 4 Corner Cheese Bosses + 15% Defeat Hazard!)
    'Lab' => [4, 'Sector-X Containment Wing', 'Code Cheddar Emergency in Dr. Narrrf’s own Lab! Decode bio-laser glyphs, pull the quarantine slever, and face the escaped Corner Boss: the Cheese Destroyer!', [
        ['Escaped GreenSpikyBlob & Alien Pack', 'ambush', 330, 27, 26, 'Shattered cryo-pods unleash Lab Aliens and mutated GreenSpikyBlobs across the catwalk.', 'Upgraded Genetic Armor and Fitness shrug off the bio-ambush.', 'Corrosive serum floods the corridor and triggers airlock lockdown.'],
        ['Sector-X Security Glyph Matrix', 'tactical', 360, 29, 28, 'Adaptive Temple glyphs rewrite their puzzle sequence after every step.', 'Trained Education hacks Brain’s override code and drops the laser wall!', 'Without Education, the glyph grid zaps the crew off the bridge.'],
        ['Corner Boss: Cheese Destroyer', 'enrage', 400, 32, 32, 'The colossal Cheese Destroyer looms in Corner Quadrant X: “The hunt shall consume all... yet you persist!”', 'Combined Weapons, Education, and Genetic Gear topple the Destroyer and seal Sector-X!', 'Its enraged devour-wave blasts the squad out the lab doors.'],
    ]],
    'Comic-style Cheese Lab' => [4, 'Halftone Reactor Core', '“ZAP! POW! NARF!” Push halftone comic-blocks onto Fondue Vats and defeat the towering Corner Boss Cheese God Cake (“The divine slice grants eternal flavor!”).', [
        ['Zap-Glyph Wizard & Armabee', 'tactical', 335, 28, 28, 'Comic-panel Wizard Blobs and electric Armabees scramble the reactor slever.', 'Smart Education counters ground the arc-lightning cleanly.', 'Speech-bubble shockwaves knock unprepared crews off the catwalk.'],
        ['Corner Boss: Cheese God Cake', 'guard', 395, 31, 34, 'The mythic Cheese God Cake rises over the Fondue Core: “The divine slice grants eternal flavor!”', 'Heavy Weapons and Attack Accessories slice through its frosted armor for the Core!', 'Molten frosting and fondue seal the reactor blast doors.'],
    ]],
    'Cannabis Lab' => [4, 'Botanical Bio-Dome', 'Solve UV spectrum glyph riddles, pull the greenhouse mist-slever, and evict the Mushroom King’s brood from Dr. Narrrf’s Master Elixir Distillery!', [
        ['Bio-Silk Spider Eggs & Mushnub', 'ambush', 340, 28, 27, 'Glowing Spider Eggs and Evolved Mushnubs burst from hydroponic secret shelves.', 'Endurance and Genetic Outfits filter the drowsy spores with ease.', 'Thick pollen haze lulls the vanguard to sleep mid-hallway.'],
        ['UV Glyph Warden & Mushroom King', 'tactical', 395, 31, 30, 'The crowned Mushroom King bends UV glyph beams across the Elixir Vat.', 'Education mastery refracts the beams and secures the Master Elixir cache!', 'Blinding UV arcs force an emergency dome exit.'],
    ]],
    'Dark City' => [4, 'Midnight Spire Overpass', 'Pull hidden alley elevator slevers up to the neon rooftop, align shadow-glyphs, and battle a nocturnal Phoenix Scout for the Black-Rind Syndicate Core.', [
        ['Alley Blue Demon & Ninja Pack', 'ambush', 345, 29, 27, 'Stealth Lab Ninjas and a Blue Demon ambush the rooftop Cheese Platform.', 'Alert veterans parry the strike and lock the overpass push-block.', 'Grapple-hooks yank under-trained scouts off the high-rise ledge.'],
        ['Neon-Wing Phoenix Vanguard', 'guard', 405, 32, 34, 'A juvenile Level-6 Phoenix swoops across the spire in scorching flame patterns!', 'High Weapons and ranged gear clip its fire-shield and claim the Black-Rind Core!', 'Diving flame-trails scorch the rooftop landing pad.'],
    ]],
    'Dark Mansion' => [4, 'Candlelit Parlour Crypt', 'Yank the brass candlestick slever on Brain’s library shelf, solve the portrait glyph riddle, and face the Corner Boss Cheese Emperor in the Velvet Crypt!', [
        ['Crypt Ghost Skull & Orc Knights', 'guard', 345, 28, 33, 'Armored Orc Skulls and screaming Ghost Skulls block the grand cellar stair.', 'Flanking fire and Genetic Weapons shatter their haunted shields.', 'Cursed broadswords drive weak squads back into the foyer.'],
        ['Corner Boss: Cheese Emperor', 'tactical', 400, 31, 30, 'From the crypt corner throne, the Cheese Emperor decrees: “The throne of cheese awaits the worthy. Are you?”', 'Education breaks his imperial glyph ward and claims the Vintage Manor Brie!', 'Imperial rune-chains banish the crew beyond the iron gates.'],
    ]],
    'Haunted Castle' => [4, 'Gargoyle Keep Battlements', 'Shove gargoyle stone blocks onto drawbridge plates, dodge castle Bear Traps, and challenge Corner Boss Cheese King (“Bow before the crown of cheddar!”).', [
        ['Keep Alien Spider Queen', 'ambush', 350, 29, 34, 'A monstrous Alien Spider drops from the belltower rafters over her Egg clutch.', 'Genetic Armor and steady Weapons cleave through her iron-hard silk.', 'Bell-tower webs pin the expedition on the battlements.'],
        ['Corner Boss: Cheese King', 'tactical', 405, 32, 31, 'Atop the banquet throne, the Cheese King roars: “Bow before the crown of cheddar!”', 'Education unravels his royal rune-shield and wins the Royal Castle Wheel!', 'Crowned cheddar meteors hammer the drawbridge shut.'],
    ]],
    'Mystical Forest' => [4, 'Starlight Elder Grove', 'Floating runestone push-blocks only answer to trained Education and magical Genetic Accessories—align them to wake the Elder Forest Dragon’s Star-Curd Shrine!', [
        ['Runestone Wizard & Hywirl Choir', 'tactical', 350, 29, 30, 'Arcane Wizards and swirling Hywirls weave mirror-glyph illusions through the oaks.', 'Trained Spells & Crafting pierce the mirage and unseal the hollow slever.', 'Enchanted vines loop the lost squad back to the forest edge.'],
        ['Emerald Star-Curd Dragon', 'enrage', 415, 33, 32, 'An Evolved Forest Dragon surges with starlight over the ancient cheese shrine.', 'Relentless team synergy breaks its rage and claims the Star-Curd Relic!', 'Blinding starfire scatters the crew from the glade.'],
    ]],
    'Mushroom Magic' => [4, 'Mycelium Spore Sanctum', 'Bounce across giant glowing Cheese-Cap Platforms, pull spore-stem slevers, and dethrone the Evolved Mushroom King for Narrrf’s Truffle-Gouda Core!', [
        ['Spore-Glyph Mushnub Evolved', 'tactical', 355, 29, 30, 'Three Evolved Mushnubs chant harmonic glyph-rings around the cap bridge.', 'Counter-spells silence the chorus and lock the spore bridge steady.', 'Hallucinogenic spores scramble the crew’s target locks.'],
        ['Sovereign Mushroom King & Glub', 'guard', 420, 33, 35, 'The giant Mushroom King and an Evolved Glub guard the Truffle-Gouda Sanctuary.', 'Upgraded Weapons and Accessories crack his royal cap wide open!', 'Regenerating mycelium walls seal the inner cavern.'],
    ]],

    // Chapter 5 — Master Expeditions (7 worlds: All 3 Lab Trees + High Genetic Gear mandatory; Phoenix Wing Trials + Empowered Corner Bosses + 22% Defeat Hazard!)
    'Burning Warcamp' => [5, 'Ashen Siege Bastion', 'Push obsidian blocks across magma moats, pull the war-horn slever, and survive a blistering aerial Phoenix trial over the Smoked Magma-Rind Vault!', [
        ['Cinder Alien Spider & Blue Demon', 'guard', 395, 32, 38, 'Lava-plated Spiders and a towering Blue Demon hold the iron portcullis.', 'Master Weapons and Attack Gear shatter their molten armor.', 'Searing heatwaves push under-geared squads back over the moat.'],
        ['Molten Wing Phoenix Trial', 'enrage', 455, 36, 36, 'A fiery Level-6 Phoenix sweeps the courtyard in multi-phase dive patterns!', 'Disciplined 3-tree coordination grounds the Phoenix and claims the Magma-Rind!', 'A 15-pattern firestorm clears the siege courtyard.'],
    ]],
    'Medieval Warfield' => [5, 'Iron Crown Siege Line', 'Breach castle catacombs, rotate three heraldic glyph shields, and face the armored return of the Cheese Emperor for the Royal Cheddar Crown!', [
        ['Catacomb Orc Skull & Alpaking Charge', 'ambush', 400, 33, 36, 'Evolved Alpakings and Orc Skull knights thunder out of the siege smoke.', 'Master Fitness and Genetic Outfits absorb the brutal lance charge.', 'The armored stampede splits an unprepared formation in two.'],
        ['Heraldic Block Goleling Evolved', 'guard', 455, 35, 40, 'Twin Evolved Golelings lock the counterweighted drawbridge push-blocks.', 'Precision Weapons fire cracks their stone cores and drops the bridge.', 'Crossbow and boulder volleys pin the vanguard in the ditch.'],
        ['War-Crowned Cheese Emperor', 'tactical', 480, 37, 38, 'The Cheese Emperor commands shifting battlefield glyphs: “The throne of cheese awaits the worthy!”', 'Supreme Education predicts every rune shift and claims the Cheddar Crown!', 'Imperial counter-glyphs shatter the siege assault.'],
    ]],
    'Execution Chamber' => [5, 'The Pendulum Vault', 'Jam swinging dungeon blades with heavy stone push-blocks, pull the rack-room slever, and rescue Brain’s locked Genesis Lab Relic Chest from the Destroyer!', [
        ['Iron-Cage Spider & Ghost Skull', 'guard', 405, 33, 39, 'Chitinous Alien Spiders and wailing Ghost Skulls guard the pendulum bridge.', 'Heavy Weapons wedge the gears and clear the narrow stone span.', 'Swinging iron pendulums clip the vanguard mid-crossing.'],
        ['Dungeon Cheese Destroyer', 'tactical', 470, 37, 37, 'In the deepest torchlit corner, the Cheese Destroyer snarls: “The hunt shall consume all... yet you persist!”', 'Deep Education breaks its shadow-chains and frees the Lab Relic Chest!', 'Runic shackles lock the dungeon blast-grate shut.'],
    ]],
    'Futuristic City' => [5, 'Orbital Skyway Citadel', 'Hack hard-light glyph bridges, pull the mag-lev slever, and blast through Cyber-Aliens & Mecha-Dragons to extract Narrrf’s Cryo-Cheddar Reactor!', [
        ['Cyber-Alien & SF13 Drone Swarm', 'tactical', 410, 34, 37, 'Armored Lab Aliens weave adaptive laser-glyphs across the skyway lift.', 'Education mastery overrides their firewall and locks the lift platform.', 'Overcharged plasma sweeps short out weak support gear.'],
        ['Orbital Dragon Evolved', 'guard', 480, 37, 42, 'A chrome-plated Evolved Dragon seals the upper Cryo-Cheddar Vault.', 'Apex Weapons and futuristic Genetic Gear melt its shield generators!', 'Orbital rail-fire forces an emergency drop-pod retreat.'],
    ]],
    'Post-Apocalyptic' => [5, 'Wasteland Reactor Ruins', 'Shove lead shield-blocks over glowing fissures, pull the bunker airlock slever, and purge fallout monsters guarding the Last Unspoiled Cheese Vault on Earth!', [
        ['Fallout Yeti & GreenSpikyBlob Horde', 'ambush', 410, 35, 35, 'Mutated Yetis and giant GreenSpikyBlobs ambush from rusted metro tunnels.', 'Master Fitness and Blue/Red Elixir shields weather the toxic surge.', 'Irradiated shockwaves force the scouts back up the crater ramp.'],
        ['Mutant Alien Spider Matriarch', 'enrage', 485, 38, 39, 'A colossal Level-6 Alien Spider Boss broods over pulsing Egg spires on the vault door.', 'Unbroken squad focus shatters her carapace and opens the Pure Cheddar Bunker!', 'Web-storms and venom force an immediate wasteland evac.'],
    ]],
    'Psychodelic Mushrooms' => [5, 'Kaleidoscope Dream Rift', '“Pinky, are you pondering what I’m pondering?” Align prism-glyph mirrors to reveal invisible Cheese Platforms and outwit the Astral Cheese God Cake!', [
        ['Prism Mushnub & Wizard Mirage', 'tactical', 415, 35, 36, 'Refracted Wizards and Evolved Mushnubs attack from four mirror corners at once.', 'High Education spots the real bodies and shatters the illusion grid.', 'Warped gravity flips the squad off the floating spore blocks.'],
        ['Astral Cheese God Cake', 'enrage', 490, 38, 39, 'Floating in cosmic frosting, the Cheese God Cake booms: “The divine slice grants eternal flavor!”', 'Full 3-tree Mousepower carves the divine slice and secures the Rift Curd!', 'Psychic sugar-waves hurl the crew back through the portal.'],
    ]],
    'City of Hearts' => [5, 'Crimson Sovereign Spire', 'Rotate heart-shaped secret shelves, solve royal court glyphs, and dethrone the Crimson Cheese King to claim the Ruby Fondue Heart!', [
        ['Royal Ninja & Alpaking Guard', 'tactical', 410, 34, 37, 'Crimson-cloaked Ninjas and Evolved Alpakings weave synchronized glyph parries.', 'Education reads the courtly tempo and opens the throne-room slever.', 'Hypnotic blade-feints disarm the vanguard on the velvet stairs.'],
        ['Sovereign Cheese King', 'guard', 480, 37, 41, 'Flanked by golden blocks, the Cheese King thunders: “Bow before the crown of cheddar!”', 'Master Weapons and Genetic Gear pierce his ruby breastplate for the crown!', 'Royal decree slams the spire’s heart-gates shut.'],
    ]],

    // Chapter 6 — Legendary Expeditions (6 worlds: Direct Precursors & Finale of the 3D Cheese Temple! 4 Corner Bosses + Alien Spider Boss + Level 6 Phoenix + 30% Defeat Hazard!)
    'Digital Grid (Tron Style)' => [6, 'Mainframe Vector Core', 'Inside Dr. Narrrf’s supercomputer! Recompile glowing Cheese Platforms mid-fight, pull data-slevers, and defeat the Digitized Four-Corner Boss firewall!', [
        ['Hard-Light Alien Spider Boss', 'guard', 465, 36, 46, 'A neon wireframe Alien Spider Matriarch seals the vector bridge with laser Eggs.', 'Apex Weapons and Genetic Accessories slice cleanly through the firewall!', 'Hard-light webs quarantine under-geared crews in null space.'],
        ['Four-Corner Hologram Council', 'tactical', 510, 39, 45, 'Holograms of Destroyer, Emperor, God Cake & King fire synchronized corner glyphs!', 'Legendary Education decodes all four corner ciphers before the clock zeroes!', 'Quad-corner glyph beams derez the squad’s momentum.'],
        ['Overclocked Cyber-Phoenix', 'enrage', 550, 42, 48, 'A 15-pattern neon Phoenix blazes out of the Mainframe Cheddar Core!', 'Full MouseGang mastery grounds the Cyber-Phoenix and claims the Master Key!', 'Overclocked plasma wings reboot the entire sector.'],
    ]],
    'Sky Battle' => [6, 'Stratosphere Citadel', 'Leap across floating storm-blocks 10,000 feet up, pull the lightning-rod slever, and duel the Apex Sky Phoenix above the Cloud-Aged Celestial Wheel!', [
        ['Thunderhead Spider & Armabee Swarm', 'ambush', 470, 37, 44, 'Evolved Armabees and gale-riding Spiders dive from stormcloud Egg pods.', 'Legendary Fitness and AIR mastery hold formation on the floating blocks.', 'Cyclone gusts blow the vanguard off the sky-bridge.'],
        ['Cloud-Corner Cheese Emperor', 'guard', 520, 40, 48, 'Atop the north sky-pillar, the Cheese Emperor guards the wind-glyph lock.', 'Relentless Weapons volleys crack his storm-plate and unlock the spire!', 'Thunderbolts shatter the boarding skiff.'],
        ['Stratosphere Phoenix Boss', 'enrage', 560, 43, 48, 'The true winged Phoenix ignites the clouds with aerial tracking fireballs!', 'Final squad rally clips the Phoenix’s crown and wins the Celestial Wheel!', 'Hurricane fire-sweeps scatter the expedition below the clouds.'],
    ]],
    'Viking Ragnarok' => [6, 'Frozen Bifrost Hall', 'Heave colossal frost-rune blocks to bridge the shattered Bifrost, pull Odin’s mead-shelf slever, and brave Yetis, Dragons & the Cheese Destroyer!', [
        ['Jotunn Yeti & Blue Demon Vanguard', 'ambush', 475, 38, 45, 'Giant frost Yetis and Blue Demons smash the icy Cheese Platforms.', 'Apex Defense Gear and Fitness withstand the earth-shaking cleave.', 'Glacial warhammers crack the ice bridge beneath your feet.'],
        ['Valkyrie Rune-Glyph Choir', 'tactical', 525, 40, 47, 'Spinning Norse glyphs rain frost-spears from all four hall corners.', 'Supreme Education shatters the wards and opens the Valhalla vault!', 'Runic ice-chains freeze the crew mid-charge.'],
        ['Ragnarok Destroyer & Frost Dragon', 'enrage', 575, 44, 50, 'The Cheese Destroyer rides an Evolved Frost Dragon over the Valhalla Mead-Cheese Hoard!', 'Legendary 3-tree synergy fells beast and boss in a song for the ages!', 'Apocalyptic frostfire claims the Bifrost hall.'],
    ]],
    'Time-Travel Tunnel' => [6, 'Chronos Paradox Nexus', 'Brain’s Flux Capacitor worked—too well! Sync past-and-future slevers across shifting eras before the Chrono-Phoenix rewinds your Genesis Lab progress!', [
        ['Paradox Alien Spider Clutch', 'ambush', 480, 38, 45, 'Time-warped Spider Eggs hatch one second before Pinky even steps near them!', 'Master Fitness outruns the paradox loop and crushes the nest.', 'Rewound timelines undo your opening volley.'],
        ['Epoch Cheese God Cake & Wizard', 'tactical', 535, 41, 48, 'Across four eras, the Cheese God Cake bends clockwork glyph rings in unison.', 'Deep Education anchors the timeline and locks the chronos blocks!', 'Temporal stasis freezes the expedition between seconds.'],
        ['Singularity Chrono-Phoenix', 'enrage', 580, 45, 51, 'An eternal Phoenix burns backward and forward through time over the Prime Cheddar Core!', 'Mythic gear, traits, and precision collapse the loop and win the Core!', 'A time-rift ejects the crew back to yesterday.'],
    ]],
    'Alien Planet' => [6, 'Curds Beyond the Stars', 'Low-gravity lunar rind caverns! Climb five monolith tower blocks, solve alien star-glyphs, and face the homeworld brood of the Level-6 Alien Spider Boss!', [
        ['Xenomorph Alien Spider Brood', 'ambush', 485, 39, 46, 'Waves of chitinous Alien Spiders erupt from glowing purple crater Eggs.', 'Alien Armor and legendary Fitness hold the low-gravity ridge!', 'Acidic webbing forces an emergency helmet seal.'],
        ['Monolith Alien & Goleling Node', 'tactical', 540, 42, 49, 'Elder Lab Aliens and Evolved Golelings warp gravity around the slever obelisk.', 'Apex Education decodes the star-glyphs and drops the crater shield!', 'Crushing 5-G gravity pins the crew to the moon dust.'],
        ['Cosmic Alien Spider Matriarch', 'enrage', 590, 46, 52, 'The supreme Alien Spider Boss rises beside the Star-Cheese Motherlode!', 'Full MouseGang firepower shatters her cosmic shell for eternal glory!', 'Sub-orbital web barrages force a shuttle launch evac.'],
    ]],
    'Narrrfs World Portal Cheese Gate' => [6, 'Apex Gate of the Mouseverse', '“Tonight, Pinky, we unlock the Cheese Temple!” Pull the final Genesis Lab secret slever, align all 47 Portal Glyphs, and face the 4 Corner Bosses, Alien Spider & Apex Phoenix!', [
        ['The Four Corner Cheese Bosses', 'guard', 495, 40, 50, 'Destroyer, Emperor, God Cake & Cheese King awaken in the four arena corners at once!', 'Apex Weapons and Genetic Gear conquer all four Corner Guardians!', 'The four corner titans wall off the Cheese Gate threshold.'],
        ['Temple Alien Spider Matriarch', 'tactical', 550, 43, 50, 'From (-20, 1, 0), the Level-6 Alien Spider Boss weaves glyph-locked Silk Pillars!', 'Supreme Education and Elixir Shields sever every rune-web cleanly!', 'Dimensional silk traps the squad short of the inner altar.'],
        ['Eternal Cheese Temple Phoenix', 'enrage', 610, 48, 54, 'Soaring from (20, 10, 0), the 15-pattern Golden Phoenix blazes over the Ultimate Lab Cheese Core!', 'All 3 Lab Trees, permanent Genesis Traits & Genetic Gear triumph—Legends of Narrrfs World!', 'A supernova wing-sweep banishes the crew back through the Cheese Gate.'],
    ]],
];

if (count($catalog) !== 47) {
    fwrite(STDERR, "Expected 47 worlds in catalog, found " . count($catalog) . "\n");
    exit(1);
}

$rows = mm_rows($db, 'SELECT level_id, background, version, config_json FROM tbl_mouse_mission_levels ORDER BY background');
if (count($rows) !== 47) {
    fwrite(STDERR, "Expected 47 DB rows, found " . count($rows) . "\n");
    exit(1);
}

$bandCosts = [
    1 => ['entry' => 250,  'recall' => 1000,  'rmin' => 500,   'rmax' => 1100,   'budget' => 500000,  'days' => [1, 2],       'min_m' => 1],
    2 => ['entry' => 600,  'recall' => 2400,  'rmin' => 1200,  'rmax' => 2600,   'budget' => 1000000, 'days' => [1, 2, 3],    'min_m' => 1],
    3 => ['entry' => 1200, 'recall' => 4500,  'rmin' => 2600,  'rmax' => 5200,   'budget' => 2000000, 'days' => [1, 2, 3, 4], 'min_m' => 2],
    4 => ['entry' => 2200, 'recall' => 8000,  'rmin' => 5000,  'rmax' => 9800,   'budget' => 3500000, 'days' => [2, 3, 4],    'min_m' => 2],
    5 => ['entry' => 3800, 'recall' => 14000, 'rmin' => 9200,  'rmax' => 17500,  'budget' => 5000000, 'days' => [2, 3, 4, 5], 'min_m' => 3],
    6 => ['entry' => 6000, 'recall' => 22000, 'rmin' => 16000, 'rmax' => 32000,  'budget' => 8000000, 'days' => [3, 4, 5],    'min_m' => 3],
];

$updated = 0;
$summary = [];
$bandStep = [];
$bandOrder = array_keys($catalog);

if (!$dryRun) {
    $db->beginTransaction();
}

// Iterate in curated Band progression order so each world inside a Band ramps smoothly
$rowsByBg = [];
foreach ($rows as $r) {
    $rowsByBg[(string)$r['background']] = $r;
}

foreach ($bandOrder as $bg) {
    $row = $rowsByBg[$bg] ?? null;
    if (!$row) {
        fwrite(STDERR, "Missing DB row for background: {$bg}\n");
        exit(1);
    }
    [$band, $title, $intro, $encSpecs] = $catalog[$bg];
    $step = $bandStep[$band] ?? 0;
    $bandStep[$band] = $step + 1;
    $old = json_decode((string)$row['config_json'], true) ?: [];
    $preset = $presets[$band];
    $econ = $bandCosts[$band];

    $encounters = [];
    foreach ($encSpecs as $e) {
        $encounters[] = [
            'name'    => $e[0],
            'tactic'  => $e[1],
            'hp'      => $e[2],
            'attack'  => $e[3],
            'defense' => $e[4],
            'intro'   => $e[5],
            'victory' => $e[6],
            'defeat'  => $e[7],
        ];
    }

    // Smooth per-world progression inside each Band
    $powStep   = [1 => 15, 2 => 30, 3 => 75, 4 => 140, 5 => 220, 6 => 320][$band];
    $costStep  = [1 => 30, 2 => 60, 3 => 120, 4 => 220, 5 => 350, 6 => 500][$band];
    $rwdStep   = [1 => 70, 2 => 150, 3 => 300, 4 => 550, 5 => 950, 6 => 1600][$band];

    $minCrewPow = (int)$preset['min_crew_power'] + $step * (int)round($powStep * 0.65);
    $recCrewPow = (int)$preset['recommended_power'] + $step * $powStep;
    $entryCost  = (int)$econ['entry'] + $step * $costStep;
    $recallCost = (int)round($entryCost * 3.8);
    $rewardMin  = (int)$econ['rmin'] + $step * $rwdStep;
    $rewardMax  = (int)$econ['rmax'] + $step * (int)round($rwdStep * 1.8);

    $minFit = (int)$preset['min_fitness'] + ($band >= 2 ? $step * 2 : 0);
    $minWep = (int)$preset['min_weapons'] + ($band >= 3 ? $step * 2 : 0);
    $minEdu = (int)$preset['min_education'] + ($band >= 4 ? $step * 2 : 0);

    $cfg = array_merge($old, $preset, [
        'active'                => true,
        'title'                 => $title,
        'intro'                 => $intro,
        'image_path'            => (string)($old['image_path'] ?? ''),
        'tier'                  => $band,
        'band'                  => $band,
        'min_mice'              => $econ['min_m'],
        'max_mice'              => (int)($preset['max_mice'] ?? 5),
        'min_fitness'           => $minFit,
        'min_weapons'           => $minWep,
        'min_education'         => $minEdu,
        'min_crew_power'        => $minCrewPow,
        'recommended_power'     => $recCrewPow,
        'entry_cost'            => $entryCost,
        'recall_cost'           => $recallCost,
        'reward_min'            => $rewardMin,
        'reward_max'            => $rewardMax,
        'budget_dspoinc'        => $econ['budget'],
        'days'                  => $econ['days'],
        'encounters'            => $encounters,
        'loot'                  => is_array($old['loot'] ?? null) ? $old['loot'] : [],
        'max_departures'        => (int)($old['max_departures'] ?? 0),
        'max_active_per_player' => (int)($old['max_active_per_player'] ?? 3),
        'equipment_limit'       => (int)($old['equipment_limit'] ?? 5),
        'background_bonus_pct'  => (int)($old['background_bonus_pct'] ?? 15),
    ]);

    $validated = mm_validate_level($db, $cfg);

    if (!$dryRun) {
        $stmt = $db->prepare('UPDATE tbl_mouse_mission_levels SET version = version + 1, config_json = ?, updated_at = CURRENT_TIMESTAMP WHERE level_id = ?');
        $stmt->execute([mm_json($validated), (int)$row['level_id']]);
    }
    $updated++;

    if (!isset($summary[$band])) {
        $summary[$band] = [
            'bg'   => $bg,
            'sims' => mm_simulate_level($db, $validated, $bg),
        ];
    }
}

if (!$dryRun) {
    $db->commit();
}

echo ($dryRun ? "[DRY-RUN] " : "") . "Calibrated {$updated}/47 backgrounds across Bands 1-6 (Pinky & Brain + 3D GLB Props).\n\n";
foreach ($summary as $band => $info) {
    echo "=== Band {$band} Sample ({$info['bg']}) ===\n";
    foreach ($info['sims'] as $s) {
        $status = $s['eligible'] ? 'READY' : 'BLOCKED';
        $outcome = $s['won'] ? 'WIN' : 'DEFEAT';
        echo sprintf("  %-42s | Power %5d / %5d | %-7s | %s (%d/%d)\n",
            $s['label'], $s['crew_power'], $s['recommended_power'], $status, $outcome, $s['chapters_won'], $s['chapters_total']);
    }
    echo "\n";
}
