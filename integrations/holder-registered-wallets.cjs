'use strict';

// Fixed read-only query: never accept SQL supplied by a Discord interaction.
// One extra row makes an incomplete inventory an error rather than a false zero.
const REGISTERED_WALLETS_SQL = "SELECT user_id,wallet FROM tbl_holder_verifications WHERE user_id IS NOT NULL AND wallet IS NOT NULL AND TRIM(wallet) <> '' ORDER BY user_id,wallet LIMIT 10001";

/** Index registered wallet associations; duplicates across members are unsafe. */
function indexRegisteredWallets(rows) {
  if (!Array.isArray(rows) || rows.length > 10000) throw Error('wallet_inventory_incomplete');
  const members=new Map(), owners=new Map();
  for (const row of rows) {
    const user=String(row?.user_id??''), wallet=String(row?.wallet??'').trim();
    if (!/^\d{17,20}$/.test(user) || !/^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(wallet)) throw Error('invalid_registered_wallet');
    if(!members.has(user))members.set(user,new Set());members.get(user).add(wallet);
    if(!owners.has(wallet))owners.set(wallet,new Set());owners.get(wallet).add(user);
  }
  return new Map([...members].map(([user,wallets])=>[user,{wallets:[...wallets].sort(),ambiguous:[...wallets].filter(w=>owners.get(w).size>1).sort(),source:'legacy_registered'}]));
}

/** Read the fixed query through an injected authenticated bridge. */
async function readRegisteredWallets(query) {
  if(typeof query!=='function')throw Error('bridge_unavailable');
  return indexRegisteredWallets(await query(REGISTERED_WALLETS_SQL,[]));
}
module.exports={REGISTERED_WALLETS_SQL,indexRegisteredWallets,readRegisteredWallets};
