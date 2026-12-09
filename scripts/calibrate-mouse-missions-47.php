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

$dbPath = $argv[1];
$dryRun = in_array('--dry-run', $argv, true);
if (!is_file($dbPath)) {
    fwrite(STDERR, "Database not found: {$dbPath}\n");
    exit(1);
}

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$presets = mm_band_presets();

/**
 * Band & lore catalog for all 47 Genesis backgrounds.
 * Counts: Band 1 (8), Band 2 (9), Band 3 (9), Band 4 (8), Band 5 (7), Band 6 (6) = 47.
 */
$catalog = [
    // Band 1 — First Expeditions (8 worlds: Pinky & Brain beginner vaults, Spider Eggs, first secret shelves)
    'Cheese Cartoon' => [1, 'Inkblot Cheddar Alley', 'Brain’s nightly plan starts here: slide the painted secret shelf to loot the Sketchbook Cheese Vault before ink-spiders hatch.', [
        ['Hatching Ink-Spider Eggs', 'ambush', 175, 22, 6, 'Pulsing ink-stained Spider Eggs crack open behind a painted bookshelf.', 'Quick mice stomp the clutch before the swarm spreads.', 'Tiny ink-spiders chase the crew back out onto the sidewalk.'],
        ['Inkwell Cellar Zombie', 'enrage', 225, 26, 8, 'A shambling ink-soaked Zombie lurches out of the cellar trapdoor.', 'The squad shoves a cartoon block onto the vault switch and escapes with the cheddar.', 'The zombie’s ink-slam pins the mice behind the floorboards.'],
    ]],
    'Golf Course' => [1, 'The Eighteen-Hole Gruyere', 'Hole 9 hides a push-block tee marker that drops into a spider-webbed caddie dungeon.', [
        ['Bunker Spider Clutch', 'ambush', 180, 23, 7, 'Silken Spider Eggs line the sand-trap tunnel beneath the green.', 'Clever footwork clears the eggs and uncovers the stone block switch.', 'Webbing tangles the crew inside the dark bunker.'],
        ['Fairway Turf-Gopher', 'guard', 235, 25, 10, 'An armored gopher blocks the glowing golf-glyph door.', 'Flanking around the flagstick cracks its brass shell wide open.', 'The gopher drives the squad straight into the water hazard.'],
    ]],
    'Beach' => [1, 'Sunbleached Shell Cove', 'Low tide uncovers a smuggler sea-cave sealed by three shell glyph plates and shore spiders.', [
        ['Driftwood Spider Eggs', 'ambush', 185, 24, 7, 'Barnacle-encrusted Spider Eggs pulse beside a secret driftwood wall.', 'Your mice crack the nest and align the tide-glyphs cleanly.', 'Sea-spiders swarm out and drive the crew back to the surf.'],
        ['Tidepool Baron Crab', 'enrage', 245, 27, 9, 'A scarred reef guardian guards the sunken cheese-rum barrel.', 'A coordinated distract-and-dash claims the cave vault.', 'Heavy claws scatter the expedition across the dunes.'],
    ]],
    'Retro Miami Backyard' => [1, 'Neon Flamingo Patio', 'Twist the pink flamingo to swing open a secret patio hatch into a synth-lit cellar.', [
        ['Poolside Neon Spider', 'guard', 190, 23, 9, 'A neon-striped Spider weaves glowing webs over the cellar stairs.', 'The crew cuts the anchor threads and slips into the cellar.', 'Sticky synth-silk herds the squad back up to the pool deck.'],
        ['Skimmer-Net Zombie', 'enrage', 250, 28, 9, 'A sun-dazed cellar Zombie lunges beside the secret block lever.', 'The crew drops a patio block on the switch and raids the cooler.', 'The zombie’s lunges force a hasty retreat over the fence.'],
    ]],
    'Poker Lounge' => [1, 'Velvet Felt Backtable', 'Pinky swore the secret cigar-shelf behind the bar leads straight to the Syndicate’s cheddar chips.', [
        ['Four-Suit Glyph Trap', 'tactical', 195, 24, 8, 'A rigged poker-glyph door flips razor cards across the secret corridor.', 'Reading the suit sequence disarms the lock cleanly.', 'Marked cards catch the squad flat-footed in the dark hall.'],
        ['Velvet-Web Widow', 'guard', 255, 28, 11, 'A bloated Velvet Spider guards its Egg sac atop the chip safe.', 'A clean flank clears the web and cracks the safe open.', 'Thick silk walls the crew out of the backroom lounge.'],
    ]],
    'Club' => [1, 'Bassline Velvet Rope', 'Subwoofer bass shakes loose a hidden wall block behind the DJ booth leading to a sub-basement vault.', [
        ['Subwoofer Cave Spider', 'guard', 200, 25, 10, 'A bass-armored Spider guards the speaker-crawlspace entrance.', 'The crew ducks under its legs and slides the secret block.', 'Shockwaves toss the squad onto the cobblestone street.'],
        ['VIP Glowstick Zombie', 'ambush', 255, 29, 8, 'A neon-eyed Zombie erupts from behind a stack of glowing crates.', 'Your mice pull the breaker and loot the backstage cheese stash.', 'The zombie horde corners the crew near the coat check.'],
    ]],
    'Music Lab' => [1, 'Resonance Sound Vault', 'Step on the glowing acoustic glyph plates in tempo to open Narrrf’s underground rehearsal dungeon.', [
        ['Acoustic Glyph Sentinel', 'tactical', 195, 24, 9, 'A ticking brass metronome guards the floor-glyph puzzle.', 'Counting the beat unlocks the secret shelf passage.', 'Off-beat swings catch the crew mid-step on the plates.'],
        ['Feedback Fang-Spider', 'enrage', 260, 30, 10, 'A shriek-charged Spider nests inside the giant amplifier cave.', 'Dampening foams muffle its screech and clear the vault.', 'Overdriven chords force a hasty retreat up the stairs.'],
    ]],
    'Racetrack' => [1, 'Checkered Pitlane', 'Push the spare tire-block onto the pit scale to drop into the underground fuel-cheese tunnel.', [
        ['Pit-Tunnel Spider Eggs', 'ambush', 205, 26, 8, 'Oily Spider Eggs cling to the tunnel ceiling above the secret block.', 'Quick reflexes burst the eggs before the hatchlings drop.', 'Hot oil slows the mice down for a bruising ambush hit.'],
        ['Trackside Pit Zombie', 'enrage', 265, 31, 10, 'A tire-armored Zombie lumbers out of the dark garage vault.', 'Spikes across the tunnel drop the zombie and open the prize crate.', 'The zombie’s wrench swings force a pitlane retreat.'],
    ]],

    // Band 2 — Trailblazers (9 worlds: Cave spiders, block puzzles, first Zombies & Wyrmlings)
    'Dark Forest' => [2, 'The Whispering Rindwood', 'Hollow oak roots hide a mossy glyph stone leading into a deep Spider-Egg cave.', [
        ['Rindwood Spider Nest', 'ambush', 210, 23, 12, 'Dozens of glowing Spider Eggs quiver beneath a giant root-arch.', 'Fitness-trained mice smash the clutch before the ambush triggers.', 'Spiderlings swarm the crew back to the forest edge.'],
        ['Moss-Scale Wyrmling', 'guard', 255, 26, 15, 'A young cave Dragon coils atop the secret shelf of ancient acorns.', 'The squad rallies under the roots and claims the woodland cache.', 'Fiery breath scatters the crew into the fog.'],
    ]],
    'Jungle' => [2, 'Canopy Vine Spire', 'Leap across vine chasms to slide a temple shelf open into a humid spider-infested ruin.', [
        ['Poison-Dart Tarantula', 'ambush', 215, 24, 12, 'Bright tarantulas drop from bromeliad ledges above the glyph door.', 'Quick reflexes deflect the opening ambush.', 'Venomous barbs sap the crew’s stamina on the rope bridge.'],
        ['Temple-Ruin Zombie', 'enrage', 265, 27, 14, 'An ancient mossy Zombie rises beside the pushable altar block.', 'Shoving the altar block seals the crypt and unlocks the idol.', 'The zombie corners the squad above the waterfall.'],
    ]],
    'Desert' => [2, 'Sunken Dune Cistern', 'Push three sandstone blocks into place before the cave floods, then purge the Scorpion-Spider den.', [
        ['Sand-Silk Spider Eggs', 'ambush', 220, 24, 13, 'Translucent Spider Eggs gleam inside a secret shelf niche.', 'The crew clears the eggs and locks the first sandstone block.', 'Sandstorms blind the mice as venomous fangs strike.'],
        ['Dune-Glass Wyrm', 'guard', 270, 27, 16, 'A sand-armored Dragon guards the buried spice & cheddar vault.', 'Concentrated strikes crack its sun-baked scales.', 'The wyrm drags the cistern chest beneath the shifting dunes.'],
    ]],
    'Philadelphia Skyline' => [2, 'Bell-Tower Rooftops', 'Climb cracked belfry shafts into a hidden attic dungeon sealed by a brass Liberty glyph.', [
        ['Belfry Web-Stalker', 'ambush', 215, 23, 13, 'Giant rooftop Spiders rappel down the bell-tower rafters.', 'Tight formation holds the narrow stone ledge.', 'Gusts and webbing knock the crew down two flights of stairs.'],
        ['Clocktower Gargoyle Drake', 'guard', 265, 27, 16, 'A stone-winged miniature Dragon perches over the secret attic vault.', 'Flanking along the girders breaks its stone plating.', 'Swooping claws force a retreat down the elevator shaft.'],
    ]],
    'Stadium' => [2, 'Floodlight Arena Bowl', 'Beneath the 50-yard turf lies a forgotten gladiator dungeon locked by heavy iron weight-blocks.', [
        ['Locker-Room Zombies', 'guard', 225, 24, 15, 'Armored undead linemen shamble out of the subterranean tunnel.', 'Crisp footwork breaks their tackle and clears the block switch.', 'Undead blockers flatten the crew at the ten-yard line.'],
        ['Jumbotron Glyph Swarm', 'tactical', 260, 26, 14, 'Aerial drones flash blinding stadium glyphs across the dark turf.', 'Cutting the floodlight relay drops the swarm.', 'Blinding glare disrupts the squad’s counterattack.'],
    ]],
    'Underground Club' => [2, 'Subterranean Cheese Cellar', 'A rotating wine-rack shelf drops into the Syndicate’s zombie-and-spider aging caverns.', [
        ['Cellar Spider Clutch', 'ambush', 225, 25, 13, 'Giant Spider Eggs pulse behind dusty vintage cheese racks.', 'Athletic leaps clear the web traps and crush the eggs.', 'Cellar spiders pin the crew against the oak barrel wall.'],
        ['Vintage Vault Zombie', 'enrage', 275, 28, 15, 'A roaring undead cellar boss swings a heavy brass crowbar.', 'Outlasting his fury opens the secret wheel rack.', 'His enraged flurry forces the mice back up the stairwell.'],
    ]],
    'Boxing Ring' => [2, 'Championship Canvas', 'Pry up the canvas mat to drop into an underground fight-pit guarded by heavy stone blocks.', [
        ['Brass-Knuckle Sparbot', 'guard', 230, 25, 16, 'A piston-driven brawler guards the pit’s secret stair.', 'Body shots wear down its heavy chest guard.', 'Uppercuts send the crew reeling through the ropes.'],
        ['Pit-Cellar Zombie Champ', 'enrage', 280, 29, 15, 'The undead heavyweight rises from behind a collapsed brick wall.', 'Surviving the late-round surge wins the underground belt.', 'A knockout hook ends the bout early.'],
    ]],
    'Golden River Casino' => [2, 'Paddlewheel Vault Deck', 'Align three roulette glyph rings under the hull to drain the flooded river-spider cave.', [
        ['Roulette Glyph Trap', 'tactical', 225, 25, 14, 'Spinning ivory glyphs fire shrapnel across the secret deck hatch.', 'Timing the spin lets the crew jam the lock.', 'Shrapnel sprays the squad before cover is reached.'],
        ['Bilge Spider Matriarch', 'enrage', 280, 28, 16, 'A bloated river Spider guards its Egg nest inside the gold safe.', 'The crew clears the nest and claims the riverboat stash.', 'Webbing and fangs drive the squad overboard.'],
    ]],
    'Easter Island' => [2, 'Basalt Moai Ridge', 'Push a fallen Moai eye-block into its glyph socket to unseal the volcanic spider cavern.', [
        ['Volcanic Spider Eggs', 'ambush', 230, 25, 14, 'Heat-hardened Spider Eggs glow inside the obsidian fissure.', 'High-speed dodges shatter the ambushers on impact.', 'Scorching ash and spiders bruise the vanguard.'],
        ['Basalt Cave Dragon', 'guard', 285, 29, 17, 'A young magma Dragon awakens behind the sliding stone shelf.', 'Striking its weathered chest scales topples the beast.', 'The dragon seals the ridge trail in molten stone.'],
    ]],

    // Band 3 — Veterans (9 worlds: Weapons + Fitness mandatory; Zombies, Spider Queens & Dragons punish weak Weapons)
    'Ancient City' => [3, 'The Vaults of Crumbledor', 'Brain’s grand blueprint: flood-blocks, marble glyphs, undead phalanxes, and a Catacomb Dragon.', [
        ['Undead Bronze Zombies', 'guard', 280, 24, 24, 'Risen bronze-armored Zombies raise shields across the aqueduct bridge.', 'Trained Weapons pierce straight through their corroded plating.', 'Without real Weapons, your strikes bounce off their bronze shields.'],
        ['Aqueduct Spider Nest', 'ambush', 300, 26, 20, 'Giant Catacomb Spiders drop from egg clusters in the arched ceiling.', 'Your veterans absorb the ambush and burn out the nest.', 'Webbing and venomous bites scatter the squad into the canal.'],
        ['Crumbledor Vault Dragon', 'enrage', 340, 29, 26, 'An ancient stone-scaled Dragon rises to guard the inner cheese treasury.', 'Focused steel and grit crack its marble-hard scales.', 'Its final roar collapses the exit passage.'],
    ]],
    'Ancient Greece' => [3, 'Acropolis Marble Trial', 'Align Apollo sun-glyphs on rotating pillars to lower the spear-gate past undead hoplites.', [
        ['Hoplite Zombie Phalanx', 'guard', 285, 25, 25, 'Undead Spartans lock bronze shields before the secret temple shelf.', 'Flanking Weapons fire splits the phalanx apart.', 'Heavy spears push an under-armed squad down the steps.'],
        ['Temple Spider-Brood', 'ambush', 310, 27, 21, 'Venomous Arachne spawns burst out of marble Egg urns.', 'Fitness and steel blunt their opening pounce.', 'Searing fangs overwhelm the tired vanguard.'],
    ]],
    'Backroom Mafia Casino' => [3, 'Syndicate Ledger Room', 'Pull the fake ledger on the Don’s secret bookshelf to enter the armored zombie-and-spider tunnel.', [
        ['Mobster Zombie Enforcers', 'ambush', 285, 26, 22, 'Undead Tommy-gunners open fire from behind overturned poker tables.', 'Veterans dive into cover, return fire, and disarm the flank.', 'Crossfire pins the expedition behind splintered chairs.'],
        ['Vault-Keeper Spider Mech', 'guard', 335, 29, 27, 'An iron-plated mechanical Spider guards the Don’s cheddar safe.', 'Trained Weapons shatter its hydraulic carapace.', 'One piston-fang strike cracks the floor beneath the crew.'],
    ]],
    'Battle of the High Seas' => [3, 'Kraken Gale Galleon', 'Counterbalance cannon-ball blocks below decks to unlock the haunted cargo hold.', [
        ['Barnacle Pirate Zombies', 'guard', 290, 25, 24, 'Drowned undead sailors rush across the splintered mainmast.', 'Sharp Weapons cleave through their coral-encrusted armor.', 'A wave sweeps poorly armed mice into the flooded bilge.'],
        ['Deep-Sea Wyrm', 'enrage', 345, 30, 24, 'A horned sea-Dragon coils over the Captain’s secret chest.', 'Severing its fins forces the beast back below.', 'The sea-Dragon crushes the mast and ends the raid.'],
    ]],
    'Battlefield' => [3, 'Barbed Trench Sector 4', 'Breach reinforced bunker doors, shoot through Trench Zombies, and clear the subterranean nest.', [
        ['Trench Zombie Horde', 'ambush', 290, 27, 22, 'Helmeted undead soldiers claw out of collapsed bunker tunnels.', 'Fitness and steady fire drop the horde before they close in.', 'Shrapnel and zombies rock the trench before counterfire lands.'],
        ['Ironclad Siege Dragon', 'guard', 350, 29, 28, 'A riveted steel-plated Dragon blocks the command bunker’s secret block.', 'Armor-piercing Weapons blows drop the armored beast.', 'Heavy flak fire forces an orderly retreat.'],
    ]],
    'Desert Battlefield' => [3, 'Scorched Oasis Redoubt', 'Shift rusted tank-tread blocks to uncover a buried ammo-cheese bunker swarming with Spiders.', [
        ['Wasteland Buggy Zombies', 'ambush', 295, 27, 23, 'Undead scavengers charge out of the mirages with rusted blades.', 'Precision shots burst their tires mid-drift.', 'Rammed bumpers scatter the crew across the ridge.'],
        ['Sand-Spider Broodmother', 'enrage', 355, 30, 26, 'A colossal desert Spider defends thousands of glowing Egg sacs.', 'Surviving its enraged frenzy purges the bunker.', 'Acid venom melts the crew’s forward cover.'],
    ]],
    'Prison Cell' => [3, 'Iron-Bar Block Nine', 'Pry loose a cell-wall block, slip through the warden’s secret shelf, and survive Block 9.', [
        ['Riot-Shield Zombie Guards', 'guard', 295, 26, 26, 'Undead wardens advance behind thick steel riot plating.', 'Flanking angles and Weapons pry the shields out of their grip.', 'Baton strikes lock an unprepared squad back behind bars.'],
        ['Cellblock Glyph Turret', 'tactical', 335, 29, 24, 'Swinging spotlights direct automated glyph locks across the yard.', 'Disabling the junction box ends the lockdown.', 'Crossfire traps the crew in the exercise yard.'],
    ]],
    'Snowy Gulag Camp' => [3, 'Frostbite Perimeter', 'Melt ice-sealed rune glyphs and descend into the frozen mine shaft past Frost-Fang Spiders.', [
        ['Frostbite Spider Pack', 'ambush', 300, 28, 22, 'White-furred cave Spiders lunge silently from frozen Egg nests.', 'Thick endurance weathers the freezing ambush.', 'The pack drives the crew back into the blizzard.'],
        ['Permafrost Mine Dragon', 'guard', 360, 30, 28, 'An ice-armored Dragon sleeps atop the sunken supply bunker.', 'Veterans crack its glacial plates and claim the rations.', 'Frost breath sweeps the squad off the ridge.'],
    ]],
    'Samurai District' => [3, 'Crimson Lantern Dojo', 'Slide shoji secret panels in sequence to unlock the Shogun’s haunted Spider-Silk Armory.', [
        ['Ronin Zombie Duelist', 'tactical', 300, 28, 24, 'An undead samurai reads your stance beside the dojo glyph altar.', 'Disciplined counterstrikes break its dark guard.', 'Lightning iaijutsu cuts short the expedition.'],
        ['O-Yoroi Jade Dragon', 'guard', 365, 31, 28, 'An armored Jade Dragon guards the pagoda’s secret basement.', 'Veterans split its scales with relentless Weapons skill.', 'Heavy tail sweeps guard the shrine steps.'],
    ]],

    // Band 4 — Elite Expeditions (8 worlds: Education + Weapons + Genetic Gear mandatory; brutal glyph/boss checks)
    'Lab' => [4, 'Sector-X Containment Wing', 'Narrrf’s rogue Lab breach! Decode bio-glyphs, smash Spider Eggs, and contain Mutant Zombies & Drakes.', [
        ['Mutant Lab Zombies', 'ambush', 330, 27, 26, 'Serum-soaked Zombies burst out of shattered Lab vats.', 'High Fitness and Gear deflect the toxic swarm.', 'Acidic claws force an emergency airlock seal.'],
        ['Security Glyph Matrix', 'tactical', 360, 29, 28, 'Laser-guided Lab glyphs recalibrate around your crew’s pattern.', 'Trained Education scrambles the targeting matrix.', 'Without Education, the glyph grid shreds the squad’s approach.'],
        ['Alpha Specimen Dragon', 'enrage', 400, 32, 32, 'A wing-clipped Lab Dragon breaks its titanium chains.', 'Combined Weapons, Education, and Genetic Gear bring it down.', 'Its enraged rampage clears the containment wing.'],
    ]],
    'Comic-style Cheese Lab' => [4, 'Halftone Reactor Core', 'Giant comic-panel blocks must be pushed into place while Zap-Spiders short-circuit the Fondue Core.', [
        ['Zap-Glyph Spider Bot', 'tactical', 335, 28, 28, 'Speech-bubble alarms blare as electric Spider legs spin glyphs.', 'Smart Education counters redirect the arc cleanly.', 'Chain lightning jolts unprepared crews off the catwalk.'],
        ['Mega-Fondue Dragon', 'guard', 395, 31, 34, 'A bubbling molten-cheese Dragon guards the reactor vault.', 'Weapons mastery cracks its pressurized boiler scales.', 'Superheated cheese seals the vault exit.'],
    ]],
    'Cannabis Lab' => [4, 'Botanical Bio-Dome', 'Navigate spore-choked caves, solve UV light-glyphs, and clear Bio-Silk Spider Eggs from the elixir vat.', [
        ['Bio-Dome Spider Clutch', 'ambush', 340, 28, 27, 'Neon-green Spider Eggs burst across glowing hydroponic shelves.', 'Endurance and antidote gear keep the crew sharp.', 'Drowsy spores stall the squad in the mist.'],
        ['Hydroponic Glyph Warden', 'tactical', 395, 31, 30, 'UV emitters flare while arcane plant-glyphs lock the airlock.', 'Tactical Education overrides shut down the UV grid.', 'Searing beams force a retreat through the glass dome.'],
    ]],
    'Dark City' => [4, 'Midnight Spire Overpass', 'Chase through secret elevator shafts into zombie-patrolled sewers and the Shadow-Spider spire.', [
        ['Sewer Horde Zombies', 'ambush', 345, 29, 27, 'Glowing-eyed alley Zombies surge out of the hidden manhole.', 'Alert veterans parry the opening ambush and push upward.', 'Swarming claws force the squad off the rooftops.'],
        ['Obsidian Gargoyle Dragon', 'guard', 405, 32, 34, 'Stealth-scaled Dragon wings block the spire’s secret roof vault.', 'High Weapons penetration cracks its obsidian core.', 'Rail-claws shatter the overpass railing.'],
    ]],
    'Dark Mansion' => [4, 'Candlelit Parlour Crypt', 'Pull the candlestick secret shelf in the library, solve the crest glyph, and purge Crypt Zombies.', [
        ['Crypt Zombie Knights', 'guard', 345, 28, 33, 'Risen skeletons and armored Zombies guard the cellar staircase.', 'Flanking precision and Weapons unpin their ancient armor.', 'Greatsword arcs drive weak crews back up the stairs.'],
        ['Chandelier Glyph Wraith', 'tactical', 400, 31, 30, 'Cursed mansion glyphs flare around an attic Spider-Egg shrine.', 'Education counters shatter its binding sigil.', 'Hexed flames chase the expedition out the foyer.'],
    ]],
    'Haunted Castle' => [4, 'Gargoyle Keep Battlements', 'Move gargoyle stone blocks to drop the drawbridge, then face Spectral Zombies and the Keep Dragon.', [
        ['Spectral Castle Zombies', 'guard', 350, 29, 34, 'Ghost-armored Zombies rattle behind the dungeon portcullis.', 'Weapons and Genetic Gear cut cleanly through spectral mail.', 'The undead guard holds the narrow stone arch.'],
        ['Necro-Glyph Spider Queen', 'tactical', 405, 32, 31, 'Arcane Spider Eggs glow around the keep’s cursed belltower.', 'Education breaks the ritual before the brood hatches.', 'Cursed bolts drain the crew’s remaining resolve.'],
    ]],
    'Mystical Forest' => [4, 'Starlight Elder Grove', 'Floating runestone glyphs only open for trained Education or Accessories gear inside the Hollow Cavern.', [
        ['Runestone Glyph Weaver', 'tactical', 350, 29, 30, 'Floating rune-blocks weave illusions between ancient oaks.', 'Education pierces the illusions and opens the secret cave.', 'Entangling roots trap the lost expedition.'],
        ['Emerald Elder Dragon', 'enrage', 415, 33, 32, 'A crystal-antlered Forest Dragon defends the heart-shrine.', 'Relentless focus breaks its enraged starlight charge.', 'Blinding breath drives the crew from the grove.'],
    ]],
    'Mushroom Magic' => [4, 'Mycelium Spore Sanctum', 'Bounce across glowing spore ledges to decode the fungal glyph altar past Spore-Weaver Spiders.', [
        ['Fungal Glyph Spiders', 'tactical', 355, 29, 30, 'Glowing mushroom-capped Spiders chant harmonic spore-glyphs.', 'Counter-spells disrupt the fungal choir cleanly.', 'Arcane spores scatter the crew’s formation.'],
        ['Morel Scale-Dragon', 'guard', 420, 33, 35, 'A dense spore-armored Dragon blocks the inner treasure ring.', 'Heavy Weapons and attack gear cleave its armored cap.', 'Regenerating scales wall off the sanctuary.'],
    ]],

    // Band 5 — Master Expeditions (7 worlds: All 3 ability trees + high Genetic Gear mandatory)
    'Burning Warcamp' => [5, 'Ashen Siege Bastion', 'Push obsidian magma-blocks over lava moats, purge Cinder Spider Eggs, and slay the Pyro-Dragon.', [
        ['Cinder-Shell Spider Herd', 'guard', 395, 32, 38, 'Molten-shelled Spiders and glowing Eggs seal the siege gate.', 'Master Weapons fire shatters the magma carapace.', 'Seething flames push under-geared crews back.'],
        ['Ashen Siege Dragon', 'enrage', 455, 36, 36, 'A towering magma Dragon coils around the warlord’s secret vault.', 'Sustained fury breaks the beast below forty percent HP.', 'Its enraged firestorm clears the ash courtyard.'],
    ]],
    'Medieval Warfield' => [5, 'Iron Crown Siege Line', 'Breach the castle catacombs, rotate heraldic glyph shields, and topple the Royal Wyrm.', [
        ['Catacomb Zombie Cavalry', 'ambush', 400, 33, 36, 'Barded undead war-steeds thunder out of the smoke.', 'Elite Fitness and defense gear absorb the brutal impact.', 'The undead charge splits the crew apart.'],
        ['Bastion Dragon Guard', 'guard', 455, 35, 40, 'Plate-armored siege knights defend the heraldic secret block.', 'Coordinated flanking cracks the iron line.', 'Crossbow volleys pin the mice behind broken shields.'],
        ['Royal Crown Dragon', 'tactical', 480, 37, 38, 'The crown-wearing Dragon directs shifting glyph formations.', 'Education mastery predicts every feint and claims the crown.', 'The dragon’s counter-formation breaks the assault.'],
    ]],
    'Execution Chamber' => [5, 'The Pendulum Vault', 'Jam swinging iron blades with secret stone blocks while surviving the Grand Inquisitor’s crypt.', [
        ['Iron-Maiden Spider', 'guard', 405, 33, 39, 'Spiked bronze Spider-constructs snap shut along the corridor.', 'Sharp Weapons wedge the hinges wide open.', 'Hydraulic fangs clamp down on the vanguard.'],
        ['Inquisitor Glyph Lich', 'tactical', 470, 37, 37, 'Arcane chains and dungeon Zombies silence untrained casters.', 'Deep Education counters turn his chains aside.', 'Runic shackles force a desperate escape.'],
    ]],
    'Futuristic City' => [5, 'Orbital Skyway Citadel', 'Hack laser-grid glyphs to drop forcefields and battle Cyber-Spiders & the Chrome Dragon.', [
        ['Cyber-Glyph Spider Swarm', 'tactical', 410, 34, 37, 'Hovering cyber-Arachnids weave adaptive laser glyphs.', 'Education disrupts the shield modulation frequency.', 'Plasma sweeps overheat unprepared gear.'],
        ['Titan Chrome Dragon', 'guard', 480, 37, 42, 'A skyscraper-tall Cyber-Dragon locks the orbital lift.', 'Heavy Weapons and Attack items melt its knee servos.', 'Railgun fire seals the skyway vault.'],
    ]],
    'Post-Apocalyptic' => [5, 'Wasteland Reactor Ruins', 'Descend into irradiated metro caves, shove lead shield-blocks, and purge Mutant Zombies & Wyrms.', [
        ['Rad-Zombie Pack', 'ambush', 410, 35, 35, 'Mutated glowing Zombies drop from rusted highway overpasses.', 'Master Fitness shrugs off the brutal opening strike.', 'Jagged scrap nets trap the forward scouts.'],
        ['Reactor Core Dragon', 'enrage', 485, 38, 39, 'A two-headed mutant Dragon nests atop pulsing Spider Eggs.', 'Unbroken focus survives its meltdown rage.', 'Radiation surges force the squad out of the crater.'],
    ]],
    'Psychodelic Mushrooms' => [5, 'Kaleidoscope Dream Rift', 'Gravity-warped cave where color-glyph mirrors reveal hidden blocks leading to the Astral Dragon.', [
        ['Prismatic Mirror Spiders', 'tactical', 415, 35, 36, 'Fractured Spider reflections strike from impossible angles.', 'High Education anchors reality and lands true blows.', 'Mirages turn the crew’s strikes against thin air.'],
        ['Astral Cap Dragon', 'enrage', 490, 38, 39, 'A colossal glowing Dragon pulses with psychic shockwaves.', 'Combined Mousepower shatters its crystal scales.', 'Psychic waves hurl the squad from the rift.'],
    ]],
    'City of Hearts' => [5, 'Crimson Sovereign Spire', 'Rotate heart-vault secret shelves, decode royal card glyphs, and defeat the Queen’s Ruby Dragon.', [
        ['Masquerade Zombie Duelists', 'tactical', 410, 34, 37, 'Masked undead bladesmen weave hypnotic glyph feints.', 'Education reads the tempo and breaks their stance.', 'Feints disarm the crew on the marble steps.'],
        ['Queen’s Ruby Dragon', 'guard', 480, 37, 41, 'A heart-crested Dragon coils around the crimson treasure safe.', 'Master Weapons pierce its gilded breastplate.', 'Royal guards seal the spire gates.'],
    ]],

    // Band 6 — Legendary Expeditions (6 worlds: Apex 3D Cheese Temple precursors; brutal multi-try bosses)
    'Digital Grid (Tron Style)' => [6, 'Mainframe Vector Core', 'Recompile vector glyph bridges mid-fight, shatter Cyber-Spider Eggs, and derez the Bit-Dragon.', [
        ['Firewall Spider Node', 'guard', 465, 36, 46, 'Hard-light Spiders and glowing Data-Eggs seal the vector bridge.', 'Apex Weapons and Attack gear slice through the grid.', 'Light-walls trap under-geared squads inside the sector.'],
        ['Kernel Glyph Sovereign', 'tactical', 510, 39, 45, 'Algorithmic glyphs adapt to every previous round.', 'High Education outsmarts the kernel’s counter-routine.', 'Kernel resets wipe the squad’s momentum.'],
        ['Overclocked Bit-Dragon', 'enrage', 550, 42, 48, 'A jagged neon Dragon surges across the mainframe core.', 'Full MouseGang synergy shatters its data spine.', 'Overclocked beams derez the expedition.'],
    ]],
    'Sky Battle' => [6, 'Stratosphere Citadel', 'Leap across floating ruin blocks, unlock the Storm Wind-Glyph, and slay the Tempest Dragon.', [
        ['Cloud-Web Sky Spiders', 'ambush', 470, 37, 44, 'Wind-borne Spiders descend from thunderhead Egg pods.', 'Legendary Fitness holds formation in the gale.', 'Lightning dives knock the crew off the airship deck.'],
        ['Sky-Fortress Zombie Crew', 'guard', 520, 40, 48, 'Armored undead sky-pirates defend the upper dock’s secret block.', 'Relentless Weapons fire ruptures their iron shields.', 'Broadside cannons sink the boarding skiff.'],
        ['Tempest Archon Dragon', 'enrage', 560, 43, 48, 'The storm Dragon unleashes roaring sky-cyclones.', 'Final rally breaks the Dragon above the clouds.', 'Hurricane force scatters the crew.'],
    ]],
    'Viking Ragnarok' => [6, 'Frozen Bifrost Hall', 'Push giant frost-rune blocks to bridge the Bifrost, purge Frost Spider Eggs, and face Nidhogg.', [
        ['Frost-Giant Zombies', 'ambush', 475, 38, 45, 'Towering frozen Zombies cleave the Bifrost ice bridge.', 'Endurance and defense gear withstand the first blow.', 'Glacial cleaves shatter the squad’s shields.'],
        ['Runic Valkyrie Glyphs', 'tactical', 525, 40, 47, 'Floating Norse rune-glyphs rain frost spears above the hall.', 'Education breaks the wards before blades collide.', 'Runic spears pin the vanguard on the bridge.'],
        ['World-Serpent Dragon', 'enrage', 575, 44, 50, 'An immortal Frost Dragon surges beneath the cracking ice.', 'Apex synergy drives the Dragon into the abyss.', 'The serpent’s fury claims the frozen hall.'],
    ]],
    'Time-Travel Tunnel' => [6, 'Chronos Paradox Nexus', 'Sync past and future glyph locks across shifting dungeons before the Chronos Dragon resets time.', [
        ['Paradox Spider Clutch', 'ambush', 480, 38, 45, 'Temporal Spiders hatch out of blinking Egg sacs ahead of your step.', 'Master Fitness survives the out-of-time ambush.', 'Time-loops undo the crew’s opening strike.'],
        ['Epoch Zombie Warden', 'tactical', 535, 41, 48, 'A four-armed undead chronomancer bends every round’s timing.', 'Education mastery anchors the timeline cleanly.', 'Temporal stasis locks the crew in amber.'],
        ['Singularity Time Dragon', 'enrage', 580, 45, 51, 'A collapsing-star Dragon surges with raw gravity.', 'Legendary gear and traits stabilize the vault.', 'Gravity tears the expedition out of the tunnel.'],
    ]],
    'Alien Planet' => [6, 'Curds Beyond the Stars', 'Low-gravity crystal caverns hide alien monolith glyphs, Xenomorph Spider Eggs, and a Cosmic Dragon.', [
        ['Xenomorph Spider Eggs', 'ambush', 485, 39, 46, 'Chitinous Spiders burst from glowing purple Egg spires.', 'Legendary Fitness and gear blunt the ambush.', 'Acid blood forces an immediate suit seal.'],
        ['Monolith Glyph Node', 'tactical', 540, 42, 49, 'Alien glyphs warp weight and trajectory mid-fight.', 'Deep Education decodes the monolith harmonics.', 'Crushing gravity pins the crew to the crater floor.'],
        ['Star-Cheese Void Dragon', 'enrage', 590, 46, 52, 'An ancient cosmic Dragon rises from the lunar cheese rind.', 'Apex MouseGang firepower brings down the leviathan.', 'Cosmic plasma forces a shuttle evacuation.'],
    ]],
    'Narrrfs World Portal Cheese Gate' => [6, 'Apex Gate of the Mouseverse', 'Brain’s ultimate blueprint: secret Lab shelves, multi-glyph Portal locks, and the 3D Cheese Temple Boss.', [
        ['Portal Spider Matriarch', 'guard', 495, 40, 50, 'An armor-plated Spider Queen guards thousands of Portal Eggs.', 'Apex Weapons and Genetic Gear crack her carapace.', 'Matriarch webs seal the dimensional archway.'],
        ['Arch-Glyph Zombie Lich', 'tactical', 550, 43, 50, 'An undead mastermind mirrors every MouseGang stratagem.', 'Supreme Education turns its own glyphs against it.', 'Counter-tactics dismantle the squad’s formation.'],
        ['Eternal Cheese Dragon', 'enrage', 610, 48, 54, 'The apex Golden Cheese Dragon awakens inside the 3D Temple Gate.', 'All three trees, specialty traits, and mythic gear triumph.', 'The Dragon banishes the expedition back to reality.'],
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
