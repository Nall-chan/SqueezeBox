/* Kachel des Testmoduls (gemeinsames Skript: libs/tile/browser.js) */
(function () {
  'use strict';
  const LMS = window.LMS;
  if (!LMS) return;
  LMS.browser({
    count: () => LMS.T('Albums'),
    tabs: () => [['albums', LMS.T('Albums')]],
    icons: { album: 'compact-disc', song: 'music' }
  });
})();
