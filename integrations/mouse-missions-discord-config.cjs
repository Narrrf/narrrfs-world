'use strict';
// Owner-selected channel is public configuration, never a credential. Flags
// remain opt-in and this module never reads, starts or restarts a bot process.
const GLORY_CHANNEL_ID='1578587560198799451';

/** Translate explicit bot environment settings into the optional notifier hook. */
function fromEnvironment(env=process.env) {
  const gloryChannelId=env.MOUSE_MISSIONS_GLORY_CHANNEL_ID||GLORY_CHANNEL_ID;
  if(!/^\d{17,20}$/.test(gloryChannelId))throw Error('Invalid mission glory channel');
  return {
    enabled:env.MOUSE_MISSIONS_NOTIFIER_ENABLED==='true',
    personalEnabled:env.MOUSE_MISSIONS_PERSONAL_NOTIFICATIONS_ENABLED==='true',
    gloryEnabled:env.MOUSE_MISSIONS_GLORY_ENABLED==='true',
    gloryChannelId,
    baseUrl:env.MOUSE_MISSIONS_BASE_URL||'https://narrrfs.world',
    intervalMs:60000,
  };
}
module.exports={GLORY_CHANNEL_ID,fromEnvironment};
