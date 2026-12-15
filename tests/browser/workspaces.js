// The 6 Quick Creation and 11 Project workspaces of the amendment, on the local demo project
// (override the ids with CG_PROJECT / CG_STORYBOARD / CG_SHOT / CG_ASSET).
const P = process.env.CG_PROJECT || '8', SB = process.env.CG_STORYBOARD || '8', SH = process.env.CG_SHOT || '37', AS = process.env.CG_ASSET || '201';

export const WORKSPACES = [
    ['03 Image Creation', '/create/image', true],
    ['04 Video Creation', '/create/video', true],
    ['05 Character Creation', '/create/character', true],
    ['06 Environment Creation', '/create/environment', true],
    ['07 Voice & Performance', '/create/performance', true],
    ['08 Sound & Music', '/create/sound', true],
    ['16 Storyboard & Animatic', `/projects/${P}/storyboards/${SB}`, false],
    ['17 Director Vision', `/projects/${P}/shots/${SH}?tab=camera`, false],
    ['19 Production Assets', `/projects/${P}/assets/${AS}`, true],
    ['20 Final Shot Image', `/projects/${P}/shots/${SH}?tab=frames`, true],
    ['21 Dialogue & Performance', `/projects/${P}/generation/voices`, false],
    ['22 Final Video', `/projects/${P}/generation/shots/${SH}?tab=video`, true],
    ['world 3D World', `/projects/${P}/world`, false],
    ['multicam Multi-Camera Studio', `/projects/${P}/multicam`, false],
    ['continuity Sequence Assembly', `/projects/${P}/shots/bridges`, false],
    ['23 Timeline & Visual Guides', `/projects/${P}/post/review`, false],
    ['24 Finishing', `/projects/${P}/post`, false],
];

export const VIEWPORTS = [
    [2560, 1440], [1920, 1080], [1536, 864], [1366, 768], [1024, 768],
    [768, 1024], [430, 932], [390, 844], [375, 667], [320, 568],
];

export const PROJECT = P;
