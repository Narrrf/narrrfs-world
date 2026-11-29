const assert = require('assert');
const fs = require('fs');
if (!fs.existsSync('./discord/commands/mousefight.js')) {
    console.log('SKIP bot-runtime expiry test: local Discord source is not tracked in this checkout');
    process.exit(0);
}
const mousefight = require('./discord/commands/mousefight.js');

const NOW = Date.parse('2026-11-28T12:00:00.000Z');
const manual = (createdAt) => ({
    fight_id: 'mfpvp_expiry_test',
    status: 'waiting',
    mode: 'pvp_challenge',
    channel_id: 'channel',
    message_id: 'message',
    created_at: createdAt,
    metadata_json: '{}'
});

async function run() {
    assert.equal(
        mousefight.isMouseFightManualPvpExpiryCandidate(
            manual('2026-11-27T12:01:00.000Z'),
            NOW
        ),
        false,
        '23:59 manual PVP must remain waiting'
    );
    assert.equal(
        mousefight.isMouseFightManualPvpExpiryCandidate(
            manual('2026-11-27T12:00:00.000Z'),
            NOW
        ),
        true,
        '24:00 manual PVP must be eligible'
    );
    assert.equal(
        mousefight.isMouseFightManualPvpExpiryCandidate({
            ...manual('2026-11-27T00:00:00.000Z'),
            metadata_json: '{"league_matchmaking":true}'
        }, NOW), false, 'automatic League PVP must be excluded'
    );
    assert.equal(mousefight.isMouseFightManualPvpExpiryCandidate({
        ...manual('2026-11-27T00:00:00.000Z'),
        mode: 'admin_bracket_event'
    }, NOW), false, 'Events must be excluded');
    assert.equal(mousefight.isMouseFightManualPvpExpiryCandidate({
        ...manual('not-a-date')
    }, NOW), false, 'missing or invalid timestamps fail closed');

    let rows = [manual('2026-11-27T12:00:00.000Z')];
    let grants = 0;
    let edits = 0;
    const client = {
        channels: {
            fetch: async () => ({
                messages: { fetch: async () => ({ edit: async () => { edits += 1; } }) }
            })
        }
    };
    const queryDb = async () => rows;
    const expireAction = async () => {
        grants += 1;
        rows = [];
        return { status: 'cancelled' };
    };
    const first = await mousefight.sweepExpiredMouseFightManualPvpChallenges(
        queryDb, client, { nowMs: NOW, expireAction }
    );
    const second = await mousefight.sweepExpiredMouseFightManualPvpChallenges(
        queryDb, client, { nowMs: NOW, expireAction }
    );
    assert.equal(first.expired, 1, 'one eligible PVP receipt expires one lobby');
    assert.equal(second.expired, 0, 'next sweep sees no waiting row and cannot duplicate');
    assert.equal(grants, 1, 'authoritative expiry runs once');
    assert.equal(edits, 1, 'Discord is updated only after the receipt');

    rows = [manual('2026-11-27T12:00:00.000Z')];
    const failed = await mousefight.sweepExpiredMouseFightManualPvpChallenges(
        queryDb, client, {
            nowMs: NOW,
            expireAction: async () => { throw new Error('backend unavailable'); }
        }
    );
    assert.equal(failed.expired, 0, 'API failure must not claim an expiry');
    assert.equal(edits, 1, 'API failure must not alter Discord presentation');

    rows = [manual('2026-11-27T12:00:00.000Z')];
    const missingMessage = await mousefight.sweepExpiredMouseFightManualPvpChallenges(
        queryDb, { channels: { fetch: async () => { const error = new Error('unknown message'); error.code = 10008; throw error; } } }, {
            nowMs: NOW,
            expireAction: async () => {
                rows = [];
                return { status: 'cancelled' };
            }
        }
    );
    assert.equal(missingMessage.expired, 1, 'a missing Discord message cannot undo a successful receipt');

    const apiSource = fs.readFileSync('./api/discord/mousefight-economy.php', 'utf8');
    for (const requiredGuard of [
        "function mousefight_economy_pvp_expire_waiting",
        "MOUSEFIGHT_PVP_EXPIRY_SECONDS",
        "league_matchmaking",
        "tbl_mousefight_rounds",
        "tbl_mousefight_dspoinc_pvp_settlements",
        "pvp_auto_expired",
        "'pvp_expire_waiting'"
    ]) {
        assert.ok(apiSource.includes(requiredGuard), `backend expiry guard missing: ${requiredGuard}`);
    }

    console.log('PASS test-mousefight-pvp-expiry-v1');
}

run().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
