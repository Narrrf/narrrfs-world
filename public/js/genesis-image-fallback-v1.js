/* Genesis image delivery only. The CID, path and stored NFT data never change. */
(function (root) {
  'use strict';
  function candidates(value) {
    const raw = String(value || '').trim();
    if (!raw) return [];
    let match = raw.match(/^ipfs:\/\/(?:ipfs\/)?([A-Za-z0-9]+)(\/[^\s?#]*)?(\?[^\s#]*)?(#\S*)?$/i);
    if (!match) match = raw.match(/^https:\/\/(?:gensuki\.4everland\.link|gateway\.pinata\.cloud|ipfs\.io)\/ipfs\/([A-Za-z0-9]+)(\/[^\s?#]*)?(\?[^\s#]*)?(#\S*)?$/i);
    if (!match) match = raw.match(/^https:\/\/([A-Za-z0-9]+)\.ipfs\.(?:w3s|dweb)\.link(\/[^\s?#]*)?(\?[^\s#]*)?(#\S*)?$/i);
    if (!match) return [raw];
    const cid=match[1], tail=(match[2] || '')+(match[3] || '')+(match[4] || '');
    return [...new Set([`https://gateway.pinata.cloud/ipfs/${cid}${tail}`,
      `https://gensuki.4everland.link/ipfs/${cid}${tail}`,
      `https://${cid}.ipfs.dweb.link${tail}`,
      `https://ipfs.io/ipfs/${cid}${tail}`])];
  }
  function retry(image, placeholder) {
    if (!image) return;
    const sources = candidates(image.getAttribute('src'));
    let attempt = Number(image.dataset.genesisImageAttempt || 0) + 1;
    image.dataset.genesisImageAttempt = String(attempt);
    if (attempt < sources.length) { image.src = sources[attempt]; return; }
    image.onerror = null;
    if (placeholder) image.src = placeholder;
    else image.style.display = 'none';
  }
  root.NarrrfsGenesisImages = Object.freeze({candidates, retry});
})(typeof window !== 'undefined' ? window : globalThis);
