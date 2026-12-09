<?php
declare(strict_types=1);

/**
 * Calibrate all 47 Mouse Missions backgrounds across Bands 1-6 with
 * thematic lore, multi-chapter tactical encounters, and population-tuned gates.
 *
 * Usage:
 *   php scripts/calibrate-mouse-missions-47.php <sandbox-sqlite-path> [--dry-run]
 */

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
    // Band 1 — First Expeditions (8 worlds: starter & solo accessible, real early bite)
    'Cheese Cartoon' => [1, 'Inkblot Cheddar Alley', 'Wobbly ink-drawn alleyways where oversized cartoon mousetraps spring on cue.', [
        ['Slapstick Snapper', 'ambush', 165, 22, 6, 'A giant wind-up spring trap drops from a painted billboard.', 'The crew slips past the bent spring and pockets the bait.', 'The spring flings the squad back onto the sidewalk.'],
        ['Inkwell Alley Cat', 'enrage', 215, 26, 8, 'A towering silhouette with glowing yellow eyes blocks the alley.', 'Your mice outmaneuver the cat into a barrel of wet ink.', 'The alley cat swipes the crew out of the cartoon strip.'],
    ]],
    'Golf Course' => [1, 'The Eighteen-Hole Gruyere', 'Manicured greens hide mechanical gophers and sand-trap ambushes.', [
        ['Brass Fairway Gopher', 'ambush', 175, 23, 7, 'A clockwork gopher erupts from Hole 7 swinging a 9-iron.', 'The crew jams its gears with a stray wedge of aged cheddar.', 'The gopher drives the squad straight into the water hazard.'],
        ['Sand-Trap Sentinel', 'guard', 225, 25, 10, 'An armored bunker crab guards the golden flagstick.', 'Flanking around the bunker cracks its shell wide open.', 'The sentinel buries the crew under a wall of bunker sand.'],
    ]],
    'Beach' => [1, 'Sunbleached Shell Cove', 'Warm tides wash up driftwood bandits and snapping shore-crabs.', [
        ['Tidepool Snapper', 'ambush', 180, 24, 7, 'A red reef crab lunges out of a hollowed coconut.', 'Quick footwork tips the crab onto its back in the surf.', 'Claws pin the crew back toward the boardwalk.'],
        ['Driftwood Seagull Baron', 'enrage', 235, 27, 9, 'A scarred gull swoops down to claim your pack rations.', 'A coordinated distract-and-dash sends the baron squawking.', 'The gull scatters the expedition across the dunes.'],
    ]],
    'Retro Miami Backyard' => [1, 'Neon Flamingo Patio', 'Pastel lawn chairs and synth-lit pool tiles hide territorial patio pests.', [
        ['Plastic Flamingo Drone', 'guard', 185, 23, 9, 'A solar-charged lawn flamingo snaps its steel beak.', 'The crew unhooks its battery pack cleanly.', 'Neon beams herd the squad off the patio deck.'],
        ['Poolside Iguana', 'enrage', 240, 28, 9, 'A sun-baked iguana lashes its tail beside the diving board.', 'The crew lures it into the shallow end and claims the stash.', 'A heavy tail sweep knocks the mice into the skimmer net.'],
    ]],
    'Poker Lounge' => [1, 'Velvet Felt Backtable', 'Smoke-hazed baize tables where crooked chip-stacks hide sharp claws.', [
        ['Sleight-of-Paw Croupier', 'tactical', 190, 24, 8, 'A tuxedoed ferret shuffles razor-edged playing cards.', 'The crew calls his bluff and flips the velvet table.', 'Marked cards catch the squad flat-footed.'],
        ['Loaded Chip Golem', 'guard', 245, 28, 11, 'Stacked clay chips animate into a rattling bouncer.', 'A clean strike to its bottom stack topples the colossus.', 'Heavy chip stacks wall the crew out of the lounge.'],
    ]],
    'Club' => [1, 'Bassline Velvet Rope', 'Subwoofer shockwaves rattle the dancefloor while bouncers patrol the VIP booth.', [
        ['Velvet-Rope Bouncer', 'guard', 195, 25, 10, 'A broad-shouldered badger blocks the strobing entrance.', 'The crew ducks under his clipboard and slips inside.', 'The bouncer tosses the squad onto the cobblestone street.'],
        ['Subwoofer Siren', 'ambush', 245, 29, 8, 'A feedback shriek erupts from the DJ booth speakers.', 'Your mice pull the main power cable just in time.', 'The bass drop shakes the crew off the stage.'],
    ]],
    'Music Lab' => [1, 'Resonance Sound Vault', 'Tuning-fork corridors vibrate with rogue sonic experiments.', [
        ['Metronome Stalker', 'tactical', 190, 24, 9, 'A ticking brass pendulum sweeps the studio floor.', 'Counting the beat lets your mice slip cleanly through.', 'Off-beat swings catch the crew mid-stride.'],
        ['Amplifier Howler', 'enrage', 250, 30, 10, 'A feedback-charged hound prowls the mixing console.', 'Dampening foams muffle its howl and end the duel.', 'Overdriven chords force a hasty retreat.'],
    ]],
    'Racetrack' => [1, 'Checkered Pitlane', 'Hot rubber and oil slicks turn every chicane into a high-speed ambush.', [
        ['Grease-Monkey Pit Viper', 'ambush', 200, 26, 8, 'A coiled mech-snake strikes from behind a stack of slicks.', 'The crew dodges the lunge and seals the pit box.', 'Hot oil slows the mice down for a bruising hit.'],
        ['Turbo Pace-Buggy', 'enrage', 260, 31, 10, 'An unmanned RC racer barrels down the main straight.', 'Spikes across the apex flip the buggy into the gravel.', 'The pace-buggy clips the squad at full throttle.'],
    ]],

    // Band 2 — Trailblazers (9 worlds: tuned for Lv 10-15 Fitness crews; tough without full squad/home terrain)
    'Dark Forest' => [2, 'The Whispering Rindwood', 'Moonlit pines conceal prowling owls and mossy root-traps.', [
        ['Bramble Boar', 'ambush', 195, 22, 12, 'A tusked boar bursts out of the fern thicket.', 'Fitness-trained mice sidestep the charge and counter.', 'Tusks drive the crew back to the forest edge.'],
        ['Hollow-Oak Owl', 'guard', 235, 25, 15, 'Silent wings descend from the canopy above the shrine.', 'The squad rallies under the roots and claims the cache.', 'Talons scatter the crew into the fog.'],
    ]],
    'Jungle' => [2, 'Canopy Vine Spire', 'Humid emerald vines hide dart-spitting flora and river stalkers.', [
        ['Thorn-Dart Frog', 'ambush', 200, 23, 12, 'Brightly spotted frogs launch barbs from bromeliad cups.', 'Quick reflexes deflect the first volley.', 'Venomous barbs sap the crew’s stamina.'],
        ['Emerald Jaguar Stalker', 'enrage', 245, 26, 14, 'Amber eyes lock onto the expedition from a mossy bough.', 'Flare torches and coordinated flanks drive it off.', 'The jaguar corners the squad above the waterfall.'],
    ]],
    'Desert' => [2, 'Sunken Dune Cistern', 'Blistering sands guard buried spice vaults and scorpion nests.', [
        ['Dune-Glass Scorpion', 'ambush', 205, 23, 13, 'A translucent stinger rises straight out of the sand.', 'The crew snaps its tail joint before it can strike twice.', 'Sandstorms blind the mice as the stinger lands.'],
        ['Mirage Sand-Wyrm', 'guard', 250, 26, 16, 'Rippling dunes part around an armored desert worm.', 'Concentrated strikes crack its sun-baked plates.', 'The wyrm drags the cistern chest beneath the dunes.'],
    ]],
    'Philadelphia Skyline' => [2, 'Bell-Tower Rooftops', 'Wind-whipped ledges above neon avenues demand nerve and endurance.', [
        ['Gargoyle Pigeon Flock', 'ambush', 200, 22, 13, 'Armored rooftop birds dive-bomb the fire escape.', 'Tight formation holds the narrow ledge.', 'Gusts knock the crew down two flights of stairs.'],
        ['Crane-Boom Enforcer', 'guard', 245, 26, 16, 'A steel-plated construction drone blocks the skyline bridge.', 'Flanking along the girders exposes its wiring.', 'Hydraulic claws force a retreat down the elevator shaft.'],
    ]],
    'Stadium' => [2, 'Floodlight Arena Bowl', 'Roaring bleachers echo as iron mascots defend the midfield vault.', [
        ['Iron Mascot Linebacker', 'guard', 210, 23, 15, 'A padded bronze bull charges out of the home tunnel.', 'Crisp footwork breaks its tackle and clears midfield.', 'The linebacker flattens the crew at the ten-yard line.'],
        ['Jumbotron Drone Swarm', 'tactical', 245, 25, 14, 'Spotlights lock on while aerial drones triangulate.', 'Cutting the floodlight relay drops the swarm.', 'Blinding glare disrupts the squad’s counterattack.'],
    ]],
    'Underground Club' => [2, 'Subterranean Cheese Cellar', 'Laser-lit brick vaults where syndicate enforcers guard vintage wheels.', [
        ['Laser-Grid Hound', 'ambush', 210, 24, 13, 'A cyber-collared hound leaps through crimson beams.', 'Athletic leaps clear the beams and stun the hound.', 'The hound pins the crew against the vault door.'],
        ['Cellar Enforcer Rat', 'enrage', 255, 27, 15, 'A scarred cellar boss swings a heavy brass crowbar.', 'Outlasting his fury opens the vintage wheel rack.', 'His enraged flurry forces the mice up the stairwell.'],
    ]],
    'Boxing Ring' => [2, 'Championship Canvas', 'Roped corners where heavyweight clockwork brawlers test raw Fitness.', [
        ['Brass-Knuckle Sparbot', 'guard', 215, 24, 16, 'A piston-driven boxer steps out from the red corner.', 'Body shots wear down its heavy chest guard.', 'Uppercuts send the crew reeling through the ropes.'],
        ['Bell-Ringer Heavyweight', 'enrage', 260, 28, 15, 'The reigning champ enters with thunderous gloves.', 'Surviving the late-round surge wins the belt.', 'A knockout hook ends the bout early.'],
    ]],
    'Golden River Casino' => [2, 'Paddlewheel Vault Deck', 'Gilded riverboat halls hide rigged roulette traps and river-pirate guards.', [
        ['Roulette-Wheel Automaton', 'tactical', 210, 24, 14, 'Spinning ivory balls fire like shrapnel across the carpet.', 'Timing the spin lets the crew jam the wheel.', 'Shrapnel sprays the squad before cover is reached.'],
        ['Riverboat Captain Gizzard', 'enrage', 260, 27, 16, 'A heavily armed pelican captain guards the paddlewheel safe.', 'The crew locks his cutlass and claims the chips.', 'Captain Gizzard drives the squad overboard.'],
    ]],
    'Easter Island' => [2, 'Basalt Moai Ridge', 'Ancient stone heads hum with tidal resonance under stormy skies.', [
        ['Moss-Clad Stone Imp', 'ambush', 215, 24, 14, 'Carved basalt figures detach from the cliffside.', 'High-speed dodges shatter the ambusher on impact.', 'Falling stone chips bruise the vanguard.'],
        ['Monolith Tide Guardian', 'guard', 265, 28, 17, 'A towering Moai awakens with glowing turquoise eyes.', 'Striking its weathered base topples the giant.', 'The monolith seals the ridge trail in stone.'],
    ]],

    // Band 3 — Veterans (9 worlds: Fitness + early Weapons required; anti-carry 2 mice)
    'Ancient City' => [3, 'The Vaults of Crumbledor', 'Sunken marble aqueducts guarded by bronze phalanxes and trapped pillars.', [
        ['Bronze Spear Sentinel', 'guard', 255, 22, 20, 'A towering bronze automaton lowers a gilded spear.', 'Weapons training pierces the joints behind its shield.', 'Spear thrusts hold the narrow bridge against you.'],
        ['Aqueduct Chimera', 'ambush', 280, 24, 18, 'A stone-winged beast drops from the broken archway.', 'Your veterans absorb the ambush and drive it down.', 'Winged strikes scatter the squad into the canal.'],
        ['Vault-Keeper Sphinx', 'enrage', 300, 26, 22, 'The ancient sphinx rises to protect the inner treasury.', 'Focused strikes crack its marble mask.', 'Its final roar collapses the exit passage.'],
    ]],
    'Ancient Greece' => [3, 'Acropolis Marble Trial', 'Sunlit colonnades where hoplite constructs test steel and shieldcraft.', [
        ['Hoplite Bronze Phalanx', 'guard', 260, 22, 22, 'Interlocking shields seal the temple steps.', 'Flanking Weapons fire splits the phalanx apart.', 'The phalanx pushes the squad down the steps.'],
        ['Oracle Flame Hound', 'ambush', 285, 24, 18, 'Braziers ignite as a two-headed hound springs.', 'Fitness and steel blunt its opening pounce.', 'Searing fangs overwhelm the tired vanguard.'],
    ]],
    'Backroom Mafia Casino' => [3, 'Syndicate Ledger Room', 'Velvet curtains hide armed enforcers and reinforced safe-doors.', [
        ['Tommy-Gun Puppeteer', 'ambush', 260, 23, 19, 'Clockwork mobsters open fire from behind poker tables.', 'Veterans dive into cover and disarm the flank.', 'Crossfire pins the expedition behind overturned chairs.'],
        ['Don Mozzarella’s Vault Guard', 'guard', 310, 26, 24, 'An iron-plated safe-cracker wields a pneumatic hammer.', 'Trained Weapons shatter its hydraulic chestplate.', 'One hammer blow cracks the floor beneath the crew.'],
    ]],
    'Battle of the High Seas' => [3, 'Kraken Gale Galleon', 'Splintered decks pitch in lightning storms while sea-beasts board.', [
        ['Barnacle Deckhand', 'guard', 265, 23, 21, 'Coral-armored sailors rush across the mainmast.', 'Sharp blades cleave through their barnacle plates.', 'A wave sweeps the crew into the bilge.'],
        ['Abyssal Kraken Tentacle', 'enrage', 315, 27, 20, 'A massive tentacle slams down onto the quarterdeck.', 'Severing its suckers forces the beast back below.', 'The tentacle crushes the mast and ends the raid.'],
    ]],
    'Battlefield' => [3, 'Barbed Trench Sector 4', 'Muddy craters and artillery shells test veteran grit and firepower.', [
        ['Trench Sapper Drone', 'ambush', 265, 24, 19, 'Burrowed mines pop from the mud as sappers rush.', 'Fitness spares the crew from the shrapnel wave.', 'Blasts rock the trench before counterfire lands.'],
        ['Ironclad Siege Walker', 'guard', 320, 26, 25, 'A riveted walking tank rumbles over the sandbags.', 'Armor-piercing Weapons blows drop the walker.', 'Heavy cannon fire forces an orderly retreat.'],
    ]],
    'Desert Battlefield' => [3, 'Scorched Oasis Redoubt', 'Mirages shimmer above rusted war-rigs and buried ammo dumps.', [
        ['Sand-Raider Buggy', 'ambush', 270, 24, 20, 'Spiked dune raiders circle at blistering speed.', 'Precision shots burst its tires mid-drift.', 'Rammed bumpers scatter the crew across the ridge.'],
        ['Siege Scorpion Mech', 'enrage', 325, 27, 23, 'A twin-cannon desert mech locks onto your position.', 'Surviving its enraged overdrive cracks the reactor.', 'Plasma volleys melt the crew’s forward cover.'],
    ]],
    'Prison Cell' => [3, 'Iron-Bar Block Nine', 'Clanging cellblocks where armored wardens patrol every catwalk.', [
        ['Riot-Shield Turnkey', 'guard', 270, 23, 24, 'A heavy warden advances behind steel riot plating.', 'Flanking angles pry the shield out of his grip.', 'Baton strikes lock the squad back behind bars.'],
        ['Watchtower Search-Golem', 'tactical', 310, 26, 21, 'Swinging spotlights direct automated turret sweeps.', 'Disabling the junction box ends the lockdown.', 'Crossfire traps the crew in the exercise yard.'],
    ]],
    'Snowy Gulag Camp' => [3, 'Frostbite Perimeter', 'Subzero blizzards sap warmth while armored sleds patrol the wire.', [
        ['Frost-Wolf Pack', 'ambush', 275, 25, 19, 'White-furred wolves lunge silently from snowdrifts.', 'Thick endurance weathers the freezing ambush.', 'The pack drives the crew back into the blizzard.'],
        ['Ice-Breaker Halftrack', 'guard', 330, 27, 24, 'An armored snowcat grinds toward the supply bunker.', 'Veterans jam its treads and claim the rations.', 'Plow blades sweep the squad off the ridge.'],
    ]],
    'Samurai District' => [3, 'Crimson Lantern Dojo', 'Cherry blossoms drift across duelists’ courtyards where precision rules.', [
        ['Ronin Steel-Puppet', 'tactical', 275, 25, 21, 'A katana-wielding construct reads your stance.', 'Disciplined counterstrikes break its guard.', 'Lightning iaijutsu cuts short the expedition.'],
        ['Shogun Armor Guardian', 'guard', 335, 28, 25, 'Lacquered o-yoroi armor gleams beneath the pagoda.', 'Veterans split the seams with relentless Weapons skill.', 'Heavy naginata sweeps guard the shrine steps.'],
    ]],

    // Band 4 — Elite Expeditions (8 worlds: Weapons + Education + Genetic Gear)
    'Lab' => [4, 'Sector-X Containment Wing', 'Humming containment tubes crack open as rogue gene-beasts break loose.', [
        ['Mutant Serum Hound', 'ambush', 300, 24, 24, 'Bio-luminescent hounds burst through shattered glass.', 'High Fitness and Gear deflect the toxic bite.', 'Acidic claws force an emergency airlock seal.'],
        ['Automated Lab Turret', 'tactical', 330, 25, 26, 'Laser-guided arms calibrate around your crew’s pattern.', 'Education skills scramble its targeting matrix.', 'Locked beams shred the squad’s approach.'],
        ['Alpha Chimera Specimen', 'enrage', 360, 28, 28, 'A multi-limbed experiment breaks its titanium chains.', 'Combined Weapons and Gear bring the specimen down.', 'Its enraged rampage clears the containment wing.'],
    ]],
    'Comic-style Cheese Lab' => [4, 'Halftone Reactor Core', 'Pop-art panels crackle with unstable cheese-plasma and mad contraptions.', [
        ['Zap-Ray Automaton', 'tactical', 305, 25, 25, 'Speech-bubble alarms blare as arc coils charge.', 'Smart Education counters redirect the arc.', 'Chain lightning jolts the crew off the catwalk.'],
        ['Mega-Fondue Mech', 'guard', 355, 27, 30, 'A bubbling vat-mech rolls on reinforced treads.', 'Weapons mastery cracks its pressurized boiler.', 'Superheated cheese seals the vault exit.'],
    ]],
    'Cannabis Lab' => [4, 'Botanical Bio-Dome', 'Dense aromatic mist hides carnivorous flora and spore-cloud guardians.', [
        ['Spore-Cloud Stalker', 'ambush', 310, 25, 24, 'Razor vines whip out from glowing hydroponic racks.', 'Endurance and antidote gear keep the crew sharp.', 'Drowsy spores stall the squad in the mist.'],
        ['Greenhouse Warden Mech', 'tactical', 355, 27, 27, 'UV emitters flare while pruning blades spin.', 'Tactical overrides shut down the UV grid.', 'Searing beams force a retreat through the airlock.'],
    ]],
    'Dark City' => [4, 'Midnight Spire Overpass', 'Rain-slicked gargoyles watch neon-lit alleys ruled by shadow syndicates.', [
        ['Shadow-Cloak Assassin', 'ambush', 315, 26, 24, 'Silent blades flash from the fire-escape shadows.', 'Alert veterans parry the opening strike.', 'Ambush wounds force the squad off the rooftops.'],
        ['Obsidian Enforcer Mech', 'guard', 365, 28, 30, 'Stealth armor absorbs stray shots in the downpour.', 'High Weapons penetration cracks its chest core.', 'Rail-batons shatter the overpass railing.'],
    ]],
    'Dark Mansion' => [4, 'Candlelit Parlour Crypt', 'Creaking floorboards and animated portraits guard forbidden heirlooms.', [
        ['Animated Suit of Mail', 'guard', 315, 25, 29, 'Empty knight armor steps off its velvet pedestal.', 'Flanking precision unpins its helm and breastplate.', 'Greatsword arcs drive the crew back down the stairs.'],
        ['Cursed Chandelier Wraith', 'tactical', 360, 28, 26, 'Spinning wax-blades hover beneath whispered hexes.', 'Education counters shatter its binding sigil.', 'Hexed flames chase the expedition out the foyer.'],
    ]],
    'Haunted Castle' => [4, 'Gargoyle Keep Battlements', 'Spectral bells toll across shattered battlements where undead knights march.', [
        ['Spectral Halberdier', 'guard', 320, 26, 30, 'Translucent armor rattles at the drawbridge gate.', 'Weapons and Genetic Gear cut through ghostly mail.', 'The halberdier holds the narrow stone arch.'],
        ['Crypt Necro-Alchemist', 'tactical', 365, 29, 27, 'Arcane sigils flare around the keep’s belltower.', 'Education breaks the ritual before it peaks.', 'Cursed bolts drain the crew’s remaining resolve.'],
    ]],
    'Mystical Forest' => [4, 'Starlight Elder Grove', 'Ancient runestones float above bioluminescent streams and guardian stags.', [
        ['Runestone Dryad', 'tactical', 320, 26, 26, 'Floating runes weave illusions between the oaks.', 'Education pierces the illusions and strikes true.', 'Entangling roots trap the lost expedition.'],
        ['Crystal-Antler Stag', 'enrage', 375, 29, 28, 'A towering silver stag defends the heart-shrine.', 'Relentless focus breaks its enraged charge.', 'Blinding starlight drives the crew from the grove.'],
    ]],
    'Mushroom Magic' => [4, 'Mycelium Spore Sanctum', 'Giant glowing caps pulse with arcane spores and fungal golems.', [
        ['Mycelium Hex-Caster', 'tactical', 325, 26, 26, 'Floating toadstool mages chant harmonic spells.', 'Counter-spells disrupt the fungal choir.', 'Arcane spores scatter the crew’s formation.'],
        ['Goliath Morel Colossus', 'guard', 380, 30, 31, 'A dense spore-armored giant blocks the sanctum.', 'Heavy Weapons and attack gear cleave its cap.', 'Regenerating bark walls off the treasure ring.'],
    ]],

    // Band 5 — Master Expeditions (7 worlds: Deep multi-tree + strong Genetic Gear; 3 qualified mice)
    'Burning Warcamp' => [5, 'Ashen Siege Bastion', 'Blazing catapults and molten barricades guard the warlord’s inner tent.', [
        ['Cinder-Shield Vanguard', 'guard', 350, 28, 34, 'Red-hot shields form a wall before the siege gate.', 'Master Weapons fire shatters the molten plating.', 'Seething flames push the vanguard back.'],
        ['Siege Warlord Pyre', 'enrage', 400, 32, 32, 'A towering armored brute swings a flaming mace.', 'Sustained fury breaks him below forty percent HP.', 'His enraged whirlwind clears the ash courtyard.'],
    ]],
    'Medieval Warfield' => [5, 'Iron Crown Siege Line', 'Trebuchet barrages shake the muddy hill as heavy cavalry charges.', [
        ['Armored Siege Lancer', 'ambush', 355, 29, 32, 'Barded war-steeds thunder out of the smoke.', 'Elite Fitness and defense gear absorb the impact.', 'The lance charge splits the crew apart.'],
        ['Trebuchet Bastion Captain', 'guard', 405, 31, 36, 'Plate-armored knights guard the high banner hill.', 'Coordinated flanking cracks the iron line.', 'Crossbow volleys pin the mice behind broken shields.'],
        ['Dragon-Banner Champion', 'tactical', 420, 33, 34, 'The royal champion directs shifting shield formations.', 'Education mastery predicts every feint.', 'The champion’s counter-formation breaks the assault.'],
    ]],
    'Execution Chamber' => [5, 'The Pendulum Vault', 'Swinging iron blades and stone judges punish a single misstep.', [
        ['Iron Maiden Automaton', 'guard', 360, 29, 35, 'Spiked bronze doors snap shut along the corridor.', 'Sharp Weapons wedge the hinges wide open.', 'Hydraulic jaws clamp down on the vanguard.'],
        ['Grand Inquisitor Shade', 'tactical', 415, 33, 33, 'Arcane chains lash out to silence untrained casters.', 'Deep Education counters turn his chains aside.', 'Runic shackles force a desperate escape.'],
    ]],
    'Futuristic City' => [5, 'Orbital Skyway Citadel', 'Mag-lev rails and plasma-shielded mechs protect the skyline core.', [
        ['Plasma-Shield Interceptor', 'tactical', 365, 30, 33, 'Hovering drones weave adaptive energy barriers.', 'Education disrupts the shield modulation frequency.', 'Plasma sweeps overheat your gear.'],
        ['Titan Exo-Frame MK-IX', 'guard', 425, 33, 38, 'A skyscraper-tall security mech locks the skyway.', 'Heavy Weapons and Attack items melt its knee servos.', 'Railgun fire seals the orbital lift.'],
    ]],
    'Post-Apocalyptic' => [5, 'Wasteland Reactor Ruins', 'Irradiated scrapyards conceal scav-lords and mutated juggernauts.', [
        ['Scrap-Jaw Ambushers', 'ambush', 365, 31, 31, 'Armored scavs drop from rusted highway overpasses.', 'Master Fitness shrugs off the brutal opening strike.', 'Jagged scrap nets trap the forward scouts.'],
        ['Reactor Core Juggernaut', 'enrage', 430, 34, 35, 'A glowing mutant titan guards the pre-war vault.', 'Unbroken focus survives its meltdown rage.', 'Radiation surges force the squad out of the crater.'],
    ]],
    'Psychodelic Mushrooms' => [5, 'Kaleidoscope Dream Rift', 'Warping neon spores twist distance, gravity, and tactical perception.', [
        ['Prismatic Mirage Weaver', 'tactical', 370, 31, 32, 'Fractured reflections strike from impossible angles.', 'High Education anchors reality and lands true blows.', 'Mirages turn the crew’s strikes against thin air.'],
        ['Astral Cap Sovereign', 'enrage', 430, 34, 35, 'A colossal glowing sovereign pulses with psychic waves.', 'Combined Mousepower shatters its crystal stem.', 'Psychic shockwaves hurl the squad from the rift.'],
    ]],
    'City of Hearts' => [5, 'Crimson Sovereign Spire', 'Velvet masquerades hide razor-edged duelists and enchanted clockwork.', [
        ['Crimson Masquerade Duelist', 'tactical', 365, 30, 33, 'Masked bladesmen weave hypnotic feints in the ballroom.', 'Education reads the tempo and breaks their stance.', 'Feints disarm the crew on the marble steps.'],
        ['Queen’s Clockwork Sentinel', 'guard', 420, 33, 37, 'A heart-crested colossus guards the ruby treasury.', 'Master Weapons pierce its gilded chestplate.', 'Royal guards seal the spire gates.'],
    ]],

    // Band 6 — Legendary Expeditions (6 worlds: Apex endgame MouseGang 3-5 mice + deep stats)
    'Digital Grid (Tron Style)' => [6, 'Mainframe Vector Core', 'Light-cycle highways and firewall titans test apex MouseGang squads.', [
        ['Firewall Sentinel Node', 'guard', 410, 32, 42, 'Hard-light barriers snap shut around the vector bridge.', 'Apex Weapons and Attack gear slice through the grid.', 'Light-walls trap the squad inside the sector.'],
        ['System Kernel Sovereign', 'tactical', 450, 35, 40, 'Algorithmic strikes adapt to every previous round.', 'High Education outsmarts the kernel’s counter-routine.', 'Kernel resets wipe the squad’s momentum.'],
        ['Overclocked Bit-Dragon', 'enrage', 485, 38, 42, 'A jagged neon serpent surges across the core.', 'Full MouseGang synergy shatters its data spine.', 'Overclocked beams derez the expedition.'],
    ]],
    'Sky Battle' => [6, 'Stratosphere Citadel', 'Gale-force cloudbanks surround floating dreadnoughts above the world.', [
        ['Storm-Wing Interceptor', 'ambush', 415, 33, 38, 'Jet-propelled griffins dive out of thunderheads.', 'Legendary Fitness holds formation in the gale.', 'Lightning dives knock the crew off the airship deck.'],
        ['Sky-Fortress Colossus', 'guard', 460, 36, 44, 'A brass-armored dreadnought blocks the upper dock.', 'Relentless Weapons fire ruptures its lift engines.', 'Broadside cannons sink the boarding skiff.'],
        ['Tempest Archon', 'enrage', 495, 39, 42, 'The storm lord unleashes roaring cyclones.', 'Final rally breaks the archon above the clouds.', 'Hurricane force scatters the crew.'],
    ]],
    'Viking Ragnarok' => [6, 'Frozen Bifrost Hall', 'Shattered frost bridges lead straight to immortal giant warbands.', [
        ['Frost-Giant Berserker', 'ambush', 420, 34, 40, 'A towering frost axe cleaves the Bifrost ice.', 'Endurance and defense gear withstand the first blow.', 'Glacial cleaves shatter the squad’s shields.'],
        ['Runic Valkyrie Guard', 'tactical', 465, 36, 42, 'Spear-maidens weave rune-wards above the hall.', 'Education breaks the wards before blades collide.', 'Runic spears pin the vanguard on the bridge.'],
        ['World-Serpent Avatar', 'enrage', 510, 40, 45, 'Venomous coils surge beneath the cracking ice.', 'Apex synergy drives the serpent into the abyss.', 'The serpent’s fury claims the frozen hall.'],
    ]],
    'Time-Travel Tunnel' => [6, 'Chronos Paradox Nexus', 'Fractured centuries collide inside swirling wormholes of brass and starlight.', [
        ['Paradox Hound Pack', 'ambush', 425, 34, 40, 'Temporal hounds blink ahead of your first step.', 'Master Fitness survives the out-of-time ambush.', 'Time-loops undo the crew’s opening strike.'],
        ['Epoch Clockwork Warden', 'tactical', 475, 37, 44, 'A four-armed chronomancer bends every round’s timing.', 'Education mastery anchors the timeline cleanly.', 'Temporal stasis locks the crew in amber.'],
        ['Singularity Core', 'enrage', 515, 41, 46, 'Collapsing timelines surge with raw gravity.', 'Legendary gear and traits stabilize the vault.', 'Gravity tears the expedition out of the tunnel.'],
    ]],
    'Alien Planet' => [6, 'Curds Beyond the Stars', 'Low-gravity crystal craters hide cosmic leviathans and alien monoliths.', [
        ['Xenomorph Carapace Stalker', 'ambush', 430, 35, 42, 'Chitinous hunters drop from purple crystal spires.', 'Legendary Fitness and gear blunt the ambush.', 'Acid blood forces an immediate suit seal.'],
        ['Gravity Monolith Node', 'tactical', 480, 38, 45, 'Alien glyphs warp weight and trajectory mid-fight.', 'Deep Education decodes the monolith harmonics.', 'Crushing gravity pins the crew to the crater floor.'],
        ['Star-Cheese Leviathan', 'enrage', 525, 42, 48, 'An ancient cosmic titan rises from the lunar rind.', 'Apex MouseGang firepower brings down the leviathan.', 'Cosmic plasma forces a shuttle evacuation.'],
    ]],
    'Narrrfs World Portal Cheese Gate' => [6, 'Apex Gate of the Mouseverse', 'The final dimensional threshold where every Genesis trait, ability, and relic is tested.', [
        ['Gatekeeper Rind Titan', 'guard', 440, 36, 46, 'Ancient cheese-gold armor gleams before the portal.', 'Apex Weapons and Genetic Gear crack the titan’s crest.', 'Titan shields seal the dimensional archway.'],
        ['Arch-Strategist Shade', 'tactical', 490, 39, 46, 'A mirror of every MouseGang tactic stands in your path.', 'Supreme Education turns its own stratagems against it.', 'Counter-tactics dismantle the squad’s formation.'],
        ['Eternal Cheese Sovereign', 'enrage', 540, 44, 50, 'The apex sovereign awakens inside the portal heart.', 'All three trees, specialty traits, and mythic gear triumph.', 'The sovereign banishes the expedition back to reality.'],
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

if (!$dryRun) {
    $db->beginTransaction();
}

foreach ($rows as $row) {
    $bg = (string)$row['background'];
    if (!isset($catalog[$bg])) {
        fwrite(STDERR, "Missing background in catalog: {$bg}\n");
        exit(1);
    }
    [$band, $title, $intro, $encSpecs] = $catalog[$bg];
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

    $cfg = array_merge($old, $preset, [
        'active'             => true,
        'title'              => $title,
        'intro'              => $intro,
        'image_path'         => (string)($old['image_path'] ?? ''),
        'tier'               => $band,
        'band'               => $band,
        'min_mice'           => $econ['min_m'],
        'max_mice'           => 5,
        'entry_cost'         => $econ['entry'],
        'recall_cost'        => $econ['recall'],
        'reward_min'         => $econ['rmin'],
        'reward_max'         => $econ['rmax'],
        'budget_dspoinc'     => $econ['budget'],
        'days'               => $econ['days'],
        'encounters'         => $encounters,
        'loot'               => is_array($old['loot'] ?? null) ? $old['loot'] : [],
        'max_departures'     => (int)($old['max_departures'] ?? 0),
        'max_active_per_player' => (int)($old['max_active_per_player'] ?? 3),
        'equipment_limit'    => (int)($old['equipment_limit'] ?? 5),
        'background_bonus_pct' => (int)($old['background_bonus_pct'] ?? 15),
    ]);

    $validated = mm_validate_level($db, $cfg);

    if (!$dryRun) {
        $stmt = $db->prepare('UPDATE tbl_mouse_mission_levels SET version = version + 1, config_json = ?, updated_at = CURRENT_TIMESTAMP WHERE level_id = ?');
        $stmt->execute([mm_json($validated), (int)$row['level_id']]);
    }
    $updated++;

    // Sample simulation for Band representative report (first world of each band)
    if (!isset($summary[$band])) {
        $summary[$band] = [
            'bg' => $bg,
            'sims' => mm_simulate_level($db, $validated, $bg),
        ];
    }
}

if (!$dryRun) {
    $db->commit();
}

echo ($dryRun ? "[DRY-RUN] " : "") . "Calibrated {$updated}/47 backgrounds across Bands 1-6.\n\n";
foreach ($summary as $band => $info) {
    echo "=== Band {$band} Sample ({$info['bg']}) ===\n";
    foreach ($info['sims'] as $s) {
        $status = $s['eligible'] ? 'READY' : 'BLOCKED';
        $outcome = $s['won'] ? 'WIN' : 'DEFEAT';
        echo sprintf("  %-42s | Power %4d / %4d | %-7s | %s (%d/%d)\n",
            $s['label'], $s['crew_power'], $s['recommended_power'], $status, $outcome, $s['chapters_won'], $s['chapters_total']);
    }
    echo "\n";
}
