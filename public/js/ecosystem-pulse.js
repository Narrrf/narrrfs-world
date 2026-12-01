/*
 * Public homepage ecosystem totals.
 *
 * This reads only the fixed aggregate response from economy-pulse.php. It
 * intentionally has no account, wallet, score-submission, or reward action.
 */
(() => {
  'use strict';

  const endpoint = '/api/user/economy-pulse.php';
  const requiredKeys = [
    'total_supply', 'community_players', 'score_records',
    'completed_mousefights', 'frozen_dspoinc', 'staked_percent_bps',
    'reward_members_7d', 'reward_events_7d',
    'lootbox_opens_7d', 'lootbox_winners_7d', 'airdrop_recipients_7d',
    'airdrop_members_7d', 'airdrop_batches_7d',
  ];
  const numberFormat = new Intl.NumberFormat('de-DE');

  function setStatus(message) {
    const status = document.getElementById('ecosystem-pulse-status');
    if (status) status.textContent = message;
  }

  function setMetric(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = numberFormat.format(value);
  }

  function setPercent(id, basisPoints) {
    const element = document.getElementById(id);
    if (element) {
      element.textContent = `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 }).format(basisPoints / 100)}%`;
    }
  }

  function isValidAggregate(data) {
    return data && requiredKeys.every((key) => Number.isSafeInteger(data[key]) && data[key] >= 0);
  }

  async function loadEcosystemPulse() {
    try {
      const response = await fetch(endpoint, { cache: 'no-store', credentials: 'omit' });
      const payload = await response.json();
      if (!response.ok || payload?.success !== true || !isValidAggregate(payload.data)) {
        throw new Error('public aggregate unavailable');
      }
      const data = payload.data;
      setMetric('pulse-community-players', data.community_players);
      setMetric('pulse-score-records', data.score_records);
      setMetric('pulse-mousefights', data.completed_mousefights);
      setMetric('pulse-ledger-supply', data.total_supply);
      setMetric('pulse-winner-rewards-7d', data.reward_events_7d);
      setMetric('pulse-winner-members-7d', data.reward_members_7d);
      setMetric('pulse-staked-dspoinc', data.frozen_dspoinc);
      setPercent('pulse-staked-share', data.staked_percent_bps);
      setMetric('pulse-lootbox-opens-7d', data.lootbox_opens_7d);
      setMetric('pulse-lootbox-members-7d', data.lootbox_winners_7d);
      setMetric('pulse-airdrop-recipients-7d', data.airdrop_recipients_7d);
      setMetric('pulse-airdrop-members-7d', data.airdrop_members_7d);
      setMetric('pulse-airdrop-batches-7d', data.airdrop_batches_7d);
      setStatus('Public, all-time ecosystem totals plus completed community activity from the last 7 days.');
    } catch (_error) {
      setStatus('Public ecosystem metrics are currently unavailable. Gameplay and account systems are unaffected.');
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', loadEcosystemPulse, { once: true });
  } else {
    void loadEcosystemPulse();
  }
})();
