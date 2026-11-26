const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const EXT_DIR = path.resolve(__dirname, '../../WA-GATEWAY-extension');

test('SPEC-001 Seam 1: Floating Hub button is a luxury perfect circle (50% radius)', () => {
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  assert.ok(cs.includes('border-radius: 50%') || cs.includes('border-radius:50%'), 'Floating button must have 50% border radius');
  assert.ok(cs.includes('58px'), 'Floating button must have 58px dimensions');
  assert.ok(cs.includes('aspect-ratio: 1 / 1') || cs.includes('aspect-ratio:1/1'), 'Floating button must have 1:1 aspect ratio');
  assert.ok(cs.includes('overflow: hidden') || cs.includes('overflow:hidden'), 'Floating button must have overflow: hidden');
  assert.ok(cs.includes('linear-gradient'), 'Floating button must have luxury emerald gradient');
  assert.ok(!cs.includes('id="wablast-fab" id="'), 'Floating button must have valid HTML with unique ID');
  assert.ok(!cs.includes('<img src="${iconUrl}" style="width:36px;height:36px;'), 'Floating button must not use squircle png');
});

test('SPEC-001 Seam 2: Contact scraping triggers redirect to WA Saver (https://wacontact.mikro.co.id/)', () => {
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  const nav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const contactSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ContactSidebar.18b2d6af.js'), 'utf8');
  
  assert.ok(cs.includes('https://wacontact.mikro.co.id/'), 'content-script must link to WA Saver url');
  assert.ok(nav.includes('https://wacontact.mikro.co.id/'), 'wablast-drawer-nav must link to WA Saver url');
  assert.ok(contactSidebar.includes('https://wacontact.mikro.co.id/'), 'ContactSidebar must redirect to WA Saver url');
  assert.ok(!nav.includes('{ label: "Filter Nomor", hash: "#/side/contact"'), 'Old Filter Nomor scraper pill must be removed');
});

test('SPEC-001 Seam 3: Blast composer is locked to text-only (media attachment & group blast suppressed)', () => {
  const bs = fs.readFileSync(path.join(EXT_DIR, 'www/assets/BlastSidebar.668b89b6.js'), 'utf8');
  const af = fs.readFileSync(path.join(EXT_DIR, 'www/assets/AttachFile.3d3e37d4.js'), 'utf8');
  
  // Media attachments must be hidden and suppressed
  assert.ok(af.includes('"display":"none"') || af.includes('display:"none"'), 'AttachFile component must have display:none');
  assert.ok(!bs.includes('x("",!0)'), 'BlastSidebar must not call undefined x("",!0)');
  assert.ok(bs.includes('qe("",!0)'), 'BlastSidebar must use valid imported comment node helper qe');
  assert.ok(bs.includes('modelValue:t(e).phones'), 'BlastSidebar recipient phones input must be intact');
  assert.ok(bs.includes('modelValue:t(e).text'), 'BlastSidebar message textarea must be intact');
  assert.ok(!bs.includes('onClick:le'), 'BlastSidebar must not render chat/group chat selector button');
});

test('SPEC-001 Seam 4: Ghost notification banner in HomeSidebar is completely eliminated', () => {
  const hs = fs.readFileSync(path.join(EXT_DIR, 'www/assets/HomeSidebar.4ee06528.js'), 'utf8');
  
  // The notification wrapper div.ut must never be rendered dynamically
  assert.ok(!hs.includes('e(_).showInfo&&e(_).lastInfo?'), 'Notification banner must not render dynamically in HomeSidebar');
  assert.ok(hs.includes('false?'), 'Notification banner must be deactivated');
});

test('SPEC-001 Seam 5: Campaign and Blast are separated with Campaign placed to the right of Blast on all menus', () => {
  const bs = fs.readFileSync(path.join(EXT_DIR, 'www/assets/BlastSidebar.668b89b6.js'), 'utf8');
  const nav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  const campSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/CampaignSidebar.56f68afe.js'), 'utf8');
  const campStore = fs.readFileSync(path.join(EXT_DIR, 'www/assets/campaign-store.0cc03094.js'), 'utf8');

  // BlastSidebar header & form
  assert.ok(bs.includes('KIRIM BLAST'), 'BlastSidebar title must be KIRIM BLAST');
  assert.ok(!bs.includes('Nama Campaign:'), 'BlastSidebar form must not contain Nama Campaign input');
  assert.ok(bs.includes('modelValue:t(e).phones'), 'BlastSidebar contacts must be direct input');
  assert.ok(bs.includes('modelValue:t(e).text'), 'BlastSidebar message textarea must be intact');

  // CampaignSidebar header
  assert.ok(campSidebar.includes('CAMPAIGN'), 'CampaignSidebar title must be CAMPAIGN');
  assert.ok(!campStore.includes('return"premium-required"'), 'campaign-store must not block free campaign saves');

  // Drawer nav: Campaign is placed directly to the right of Kirim Blast
  const blastNavIdx = nav.indexOf('{ label: "Kirim Blast", hash: "#/side/blast"');
  const campNavIdx = nav.indexOf('{ label: "Campaign", hash: "#/side/campaign"');
  assert.ok(blastNavIdx !== -1, 'Drawer nav must contain Kirim Blast');
  assert.ok(campNavIdx !== -1, 'Drawer nav must contain Campaign');
  assert.ok(campNavIdx > blastNavIdx, 'Campaign pill must be placed after/to the right of Kirim Blast');
  assert.ok(campNavIdx - blastNavIdx < 150, 'Campaign pill must be directly adjacent to Kirim Blast');

  // Quick menu: Campaign is placed directly adjacent to Kirim Blast
  const blastMenuIdx = cs.indexOf('data-to="/side/blast"');
  const campMenuIdx = cs.indexOf('data-to="/side/campaign"');
  assert.ok(blastMenuIdx !== -1, 'Quick menu must contain Kirim Blast');
  assert.ok(campMenuIdx !== -1, 'Quick menu must contain Campaign');
  assert.ok(campMenuIdx > blastMenuIdx, 'Campaign menu item must be placed next to Kirim Blast');
  assert.ok(campMenuIdx - blastMenuIdx < 500, 'Campaign menu item must be directly adjacent to Kirim Blast');
});

test('SPEC-001 Seam 6: Chrome Web Store identity decoupled (no key/update_url linking to WA Grab)', () => {
  const manifest = JSON.parse(fs.readFileSync(path.join(EXT_DIR, 'manifest.json'), 'utf8'));
  assert.strictEqual(manifest.key, undefined, 'manifest.json must not have hardcoded public key');
  assert.strictEqual(manifest.update_url, undefined, 'manifest.json must not have webstore update_url');
  
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  assert.ok(!cs.includes('id="wagrab"'), 'content-script must not have id="wagrab"');
  assert.ok(!cs.includes('document.getElementById("wagrab")'), 'content-script must not query wagrab element');
  
  const bg = fs.readFileSync(path.join(EXT_DIR, 'background.js'), 'utf8');
  assert.ok(!bg.includes('WAGrab'), 'background.js must not contain WAGrab string');

  const dom = fs.readFileSync(path.join(EXT_DIR, 'dom.js'), 'utf8');
  assert.ok(!dom.includes('"wagrab"'), 'dom.js must not pass wagrab identifier');
});

test('SPEC-001 Seam 7: Right Sidebar docking architecture restored (docked right, side-by-side WA Web resizing, floating FAB & quick menu preserved)', () => {
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  
  // Docked at right edge
  assert.ok(cs.includes('right:0px') || cs.includes('right: 0px'), 'Sidebar iframe must be positioned at right: 0px');
  assert.ok(cs.includes('height:100vh') || cs.includes('height: 100vh') || cs.includes('height:100%'), 'Sidebar must be full viewport height');
  assert.ok(cs.includes('width:380px') || cs.includes('width: 380px'), 'Sidebar must have 380px width');
  assert.ok(cs.includes('translateX(100%)'), 'Sidebar must slide off-screen to the right when closed');
  assert.ok(cs.includes('translateX(0)'), 'Sidebar must slide into view from the right when opened');

  // No full screen modal blur backdrop
  assert.ok(!cs.includes('rgba(15,23,42,0.5)'), 'Backdrop overlay must not block WhatsApp Web');

  // Side-by-side WhatsApp Web resizing
  assert.ok(cs.includes('window.innerWidth-d+"px"') || cs.includes('window.innerWidth - d + "px"'), 'WhatsApp Web #app must resize responsively alongside the sidebar');
  assert.ok(cs.includes('Bt=380'), 'Sidebar width Bt must be 380');

  // Floating FAB and Quick menu
  assert.ok(cs.includes('id="wablast-fab"'), 'Floating FAB button must exist');
  assert.ok(cs.includes('id="wablast-quick-menu"'), 'Quick menu popup must exist');
  assert.ok(cs.includes('Tutup / Buka Panel'), 'Quick menu must have panel toggle button');
  assert.ok(cs.includes('fab.style.right=rightOffset+"px"') && cs.includes('fab.style.bottom="24px"'), 'Floating FAB must be anchored with responsive rightOffset at bottom 24px');
  assert.ok(cs.includes('repositionFab'), 'Floating FAB must have repositionFab logic for window resize and sidebar toggle');
});

test('SPEC-001 Seam 8: Chrome Action toolbar popup renders the Quick Menu (popup.html with WA BLAST PRO, Kirim Blast, Campaign, WA Saver)', () => {
  const manifest = JSON.parse(fs.readFileSync(path.join(EXT_DIR, 'manifest.json'), 'utf8'));
  assert.strictEqual(manifest.action.default_popup, 'www/popup.html', 'default_popup must point to www/popup.html');

  const popupHtml = fs.readFileSync(path.join(EXT_DIR, 'www/popup.html'), 'utf8');
  assert.ok(popupHtml.includes('WA BLAST PRO'), 'popup.html must have WA BLAST PRO header');
  assert.ok(popupHtml.includes('Kirim Blast'), 'popup.html must contain Kirim Blast');
  assert.ok(popupHtml.includes('Campaign'), 'popup.html must contain Campaign');
  assert.ok(popupHtml.includes('WA Saver (Scrap Kontak)'), 'popup.html must contain WA Saver');
  assert.ok(popupHtml.includes('Template Pesan'), 'popup.html must contain Template Pesan');
  assert.ok(popupHtml.includes('Auto Reply Bot'), 'popup.html must contain Auto Reply Bot');
  assert.ok(popupHtml.includes('Status & Profil'), 'popup.html must contain Status & Profil');
  assert.ok(popupHtml.includes('Pengaturan'), 'popup.html must contain Pengaturan');
  assert.ok(!popupHtml.includes('integration'), 'popup.html must not contain legacy integration route');
  assert.ok(popupHtml.includes('Tutup / Buka Panel'), 'popup.html must contain Tutup / Buka Panel');
  assert.ok(popupHtml.includes('https://wacontact.mikro.co.id/'), 'popup.html must link WA Saver to wacontact url');
});

test('SPEC-001 Seam 9: Multi-platform promo footer rendered in Drawer (Web & Google Play Store)', () => {
  const nav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const css = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-theme.css'), 'utf8');

  assert.ok(nav.includes('wablast-drawer-footer'), 'wablast-drawer-nav must include footer element');
  assert.ok(nav.includes('Play Store'), 'Footer must contain Play Store link');
  assert.ok(nav.includes('Web'), 'Footer must contain Web link');
  assert.ok(css.includes('.wablast-drawer-footer'), 'wablast-theme.css must style drawer footer');
});

test('SPEC-001 Seam 10: Relocate WA Saver and Profil to Pengaturan Hub with full-height modal collision suppression', () => {
  const nav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const css = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-theme.css'), 'utf8');

  // Drawer topbar has 5 primary items, integration purged, Pengaturan points to #/side
  assert.ok(nav.includes('hash: "#/side/blast"'), 'Must have Kirim Blast hash');
  assert.ok(nav.includes('hash: "#/side/campaign"'), 'Must have Campaign hash');
  assert.ok(nav.includes('hash: "#/side/template"'), 'Must have Template hash');
  assert.ok(nav.includes('hash: "#/side/chatbot-autoreply"'), 'Must have Auto Reply hash');
  assert.ok(nav.includes('hash: "#/side"'), 'Must have Pengaturan hash pointing to #/side');
  assert.ok(!nav.includes('hash: "#/side/integration"'), 'Integration hash must be completely purged');
  assert.ok(nav.includes('currentHash.includes("side/integration")') || nav.includes('currentHash.includes("integration")'), 'Must guard and redirect legacy integration to #/side');

  // Hub exists with WA Saver embedded
  assert.ok(nav.includes('injectSettingsHub'), 'Must have injectSettingsHub function');
  assert.ok(nav.includes('https://wacontact.mikro.co.id/'), 'Must embed WA Saver tool link in settings hub');
  assert.ok(nav.includes('checkDialogPresence'), 'Must have checkDialogPresence function');

  // Modal dialog suppression rules
  assert.ok(css.includes('body:has(.q-dialog'), 'Must use CSS :has to suppress drawer bars when dialog is open');
  assert.ok(css.includes('body.wablast-has-dialog'), 'Must suppress drawer bars when wablast-has-dialog class is present');
  assert.ok(css.includes('display: none !important'), 'Drawer bars must be completely hidden during dialog view');
  assert.ok(css.includes('z-index: 99999 !important'), 'Modal dialog must have 99999 z-index');
});

test('SPEC-001 Seam 11: Auto Reply Bot file and image attachment options are completely suppressed', () => {
  const attachImg = fs.readFileSync(path.join(EXT_DIR, 'www/assets/AttachImage.cf1477dd.js'), 'utf8');
  const replySidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ChatbotReplySidebar.1fd107d8.js'), 'utf8');
  const greetingSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ChatbotGreetingSidebar.ee82128e.js'), 'utf8');
  const menuSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ChatbotMenuSidebar.73709706.js'), 'utf8');
  const chatbotSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ChatbotSidebar.1e8d1c3a.js'), 'utf8');
  const css = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-theme.css'), 'utf8');

  // AttachImage component renders empty comment node
  assert.ok(attachImg.includes('(u,r)=>(c(),v("",!0))'), 'AttachImage must return empty comment node');
  assert.ok(attachImg.includes('"display":"none"') || attachImg.includes('display:"none"'), 'AttachImage must be flagged with display:none');

  // ChatbotReplySidebar does not render AttachImage component
  assert.ok(!replySidebar.includes('a(ce,{image:'), 'ChatbotReplySidebar must not render image attachment component');
  assert.ok(replySidebar.includes('t.value.image=""'), 'ChatbotReplySidebar must reset image to empty string');

  // ChatbotGreetingSidebar does not render AttachImage component
  assert.ok(!greetingSidebar.includes('a(le,{image:'), 'ChatbotGreetingSidebar must not render image attachment component');
  assert.ok(greetingSidebar.includes('o.value.image=""'), 'ChatbotGreetingSidebar must reset image to empty string');

  // ChatbotMenuSidebar does not render AttachImage component
  assert.ok(!menuSidebar.includes('a(ee,{image:'), 'ChatbotMenuSidebar must not render image attachment component');
  assert.ok(menuSidebar.includes('s.value.image=""'), 'ChatbotMenuSidebar must reset image to empty string');

  // ChatbotSidebar does not render image icons in reply list
  assert.ok(!chatbotSidebar.includes('r.image?(V()'), 'ChatbotSidebar list must not render image icon badge');

  // Theme CSS suppresses any file/image attachment elements in chatbot
  assert.ok(css.includes('input[type="file"][accept*="image"]'), 'CSS must suppress image file inputs');
});

test('SPEC-001 Seam 12: Blast category and excel toolbar button enhancements + Campaign date NaN resilience', () => {
  const blastSidebar = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/BlastSidebar.668b89b6.js'), 'utf8');
  const listStore = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/list-store.d0e28b1c.js'), 'utf8');
  const campaignSidebar = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/CampaignSidebar.56f68afe.js'), 'utf8');

  // Excel/CSV button is now a clearly labeled text button
  assert.ok(blastSidebar.includes('label:"Import Excel / CSV"'), 'BlastSidebar must render text label "Import Excel / CSV" on the right import button');

  // BlastSidebar initializes list-store and handles category fallback gracefully
  assert.ok(blastSidebar.includes('y.init&&y.init()'), 'BlastSidebar must initialize list-store on mount');
  assert.ok(blastSidebar.includes("belum memiliki nomor kontak"), 'BlastSidebar must handle empty category with notify feedback');

  // list-store is pre-seeded with PHP backend categories
  assert.ok(listStore.includes('Pelanggan') && listStore.includes('Prospek') && listStore.includes('Reseller'), 'list-store must include default categories matching PHP backend');

  // CampaignSidebar eliminates NaN-NaN-NaN when schedule is empty
  assert.ok(campaignSidebar.includes('function Gt(n,t)'), 'CampaignSidebar must have robust date parser Gt(n, t)');
  assert.ok(campaignSidebar.includes('label:v(t.schedule||"",t)'), 'CampaignSidebar must pass campaign item to date formatter');
  assert.ok(campaignSidebar.includes('label:T(t.schedule||"",t)'), 'CampaignSidebar must pass campaign item to time formatter');
});

test('SPEC-001 Seam 13: Auto Reply Bot message processing and automated reply dispatch verification', () => {
  const chatbotStore = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/chatbot-store.d8cdacbb.js'), 'utf8');
  const bg = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/background.js'), 'utf8');
  const dom = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/dom.js'), 'utf8');

  // chatbot-store automatically enables master active switch when saving an active rule
  assert.ok(chatbotStore.includes('a.value.active=!0'), 'chatbot-store must auto-activate chatbot on saving active rule');

  // dom.js dispatches MESSAGE_UPDATED on new incoming messages
  assert.ok(dom.includes('window.Wapi.onMessageUpdate'), 'dom.js must hook Wapi.onMessageUpdate');

  // background.js receives and routes message to v0 -> h0 -> vh
  assert.ok(bg.includes('MESSAGE_UPDATED:v0'), 'background.js must route MESSAGE_UPDATED to v0');
  assert.ok(bg.includes('h0(e)'), 'v0 must invoke chatbot handler h0(e)');
  assert.ok(bg.includes('vh(r)'), 'h0 must invoke autoreply handler vh(r)');
});

test('SPEC-001 Seam 14: Contact Label navigation + Excel and CSV dual import/export + Campaign NaN badge fix', () => {
  const drawerNav = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/wablast-drawer-nav.js'), 'utf8');
  const popupHtml = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/popup.html'), 'utf8');
  const indexHtml = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/index.html'), 'utf8');
  const attachCsv = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/AttachCsv.6ca0cc26.js'), 'utf8');
  const blastSidebar = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/BlastSidebar.668b89b6.js'), 'utf8');
  const listEditSidebar = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/ListEditSidebar.27b81312.js'), 'utf8');
  const listStore = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/list-store.d0e28b1c.js'), 'utf8');
  const campaignSidebar = fs.readFileSync(path.join(__dirname, '../../WA-GATEWAY-extension/www/assets/CampaignSidebar.56f68afe.js'), 'utf8');

  // 1. Label Kontak navigation in drawer & popup
  assert.ok(drawerNav.includes('label: "Label Kontak"') && drawerNav.includes('route: "/side/list"'), 'Drawer nav must include Label Kontak item');
  assert.ok(popupHtml.includes('data-route="/side/list"') && popupHtml.includes('Label Kontak'), 'Popup menu must include Label Kontak item');

  // 2. SheetJS (XLSX) loaded in index.html
  assert.ok(indexHtml.includes('assets/xlsx.full.min.js'), 'index.html must load SheetJS library');

  // 3. AttachCsv dual support (Excel & CSV)
  assert.ok(attachCsv.includes('Attach Excel / CSV'), 'AttachCsv component must render label "Attach Excel / CSV"');
  assert.ok(attachCsv.includes('.xlsx'), 'AttachCsv file input must accept .xlsx files');
  assert.ok(attachCsv.includes('Excel Example (.xlsx)'), 'AttachCsv must provide Excel Example download link');
  assert.ok(attachCsv.includes('CSV Example (.csv)'), 'AttachCsv must provide CSV Example download link');

  // 4. Excel parsing in BlastSidebar and ListEditSidebar
  assert.ok(blastSidebar.includes('window.XLSX.read'), 'BlastSidebar must parse Excel files with SheetJS');
  assert.ok(listEditSidebar.includes('window.XLSX.read'), 'ListEditSidebar must parse Excel files with SheetJS');

  // 5. Quick manage label link in Blast category dropdown
  assert.ok(listStore.includes('__manage__') && listStore.includes('Kelola / Tambah Label'), 'listStore must include quick manage label entry');
  assert.ok(blastSidebar.includes('i.isManage||i.id==="__manage__"') && blastSidebar.includes('v.push("/side/list")'), 'BlastSidebar must route to /side/list on clicking manage label');

  // 6. Campaign date NaN badge resilience
  assert.ok(campaignSidebar.includes('!n.includes("NaN")'), 'CampaignSidebar must prevent NaN string leaks in date parser');
  assert.ok(campaignSidebar.includes('m[3]}-${m[2].padStart(2,"0') || campaignSidebar.includes('m[3]}-${m[2].padStart'), 'CampaignSidebar must extract date from name with padding');

  // 7. Verification that files are mirrored to my-extension
  const myExtBase = path.join(__dirname, '../../../WA-GATEWAY-extension/my-extension');
  assert.ok(fs.existsSync(path.join(myExtBase, 'www/assets/xlsx.full.min.js')), 'my-extension must have xlsx.full.min.js');
  const myExtPopup = fs.readFileSync(path.join(myExtBase, 'www/popup.html'), 'utf8');
  assert.ok(myExtPopup.includes('Label Kontak'), 'my-extension popup.html must include Label Kontak');
  const myExtCamp = fs.readFileSync(path.join(myExtBase, 'www/assets/CampaignSidebar.56f68afe.js'), 'utf8');
  assert.ok(myExtCamp.includes('!n.includes("NaN")'), 'my-extension CampaignSidebar must have NaN fix');
});

test('SPEC-001 Seam 15: Separate Label Kontak from external tool and eliminate contact scraping from Label Kontak', () => {
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  const drawerNav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const listEditSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ListEditSidebar.27b81312.js'), 'utf8');
  const listSidebar = fs.readFileSync(path.join(EXT_DIR, 'www/assets/ListSidebar.c91d294c.js'), 'utf8');

  // 1. Separate menus: Label Kontak is internal route /side/list, WA Saver is external link
  assert.ok(cs.includes('data-to="/side/list" style="display:flex;') && cs.includes('Label Kontak'), 'content-script must render Label Kontak menu item');
  assert.ok(!cs.includes('data-to="/side/list" data-external="https://wacontact.mikro.co.id/"'), 'WA Saver must not hijack data-to="/side/list"');
  assert.ok(!cs.includes('item.getAttribute("data-to") === "/side/list" || item.getAttribute("data-to") === "/side/contact" ? "https://wacontact.mikro.co.id/"'), 'content-script must not redirect /side/list to WA Saver');

  // 2. wablast-drawer-nav must not intercept or redirect /side/list
  assert.ok(!drawerNav.includes('currentHash.includes("side/list")'), 'wablast-drawer-nav must not intercept side/list route');
  assert.ok(drawerNav.includes('currentHash.includes("side/contact")'), 'wablast-drawer-nav still guards old contact scraper');

  // 3. Contact scraping buttons completely eliminated from ListEditSidebar
  assert.ok(!listEditSidebar.includes('label:l(s)("contact")'), 'ListEditSidebar must not render contact scraping button');
  assert.ok(!listEditSidebar.includes('label:l(s)("group")'), 'ListEditSidebar must not render group scraping button');
  assert.ok(!listEditSidebar.includes('label:l(s)("members")'), 'ListEditSidebar must not render members scraping button');

  // 4. Dedicated Attach Excel / CSV button rendered
  assert.ok(listEditSidebar.includes('label:"Attach Excel / CSV"'), 'ListEditSidebar must render Attach Excel / CSV button');

  // 5. Unrestricted label creation and saving
  assert.ok(listSidebar.includes('async function p(){return !0}'), 'ListSidebar must permit unlimited list creation');
});

test('SPEC-001 Seam 16: Settings hub UI cleanup and Advanced Web Dashboard (https://wablast.mikro.co.id/) integration', () => {
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  const popupHtml = fs.readFileSync(path.join(EXT_DIR, 'www/popup.html'), 'utf8');
  const drawerNav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const css = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-theme.css'), 'utf8');

  // 1. Advanced Web Dashboard card in settings hub
  assert.ok(drawerNav.includes('https://wablast.mikro.co.id/'), 'wablast-drawer-nav must link to advanced web dashboard https://wablast.mikro.co.id/');
  assert.ok(drawerNav.includes('wablast-advanced-card'), 'wablast-drawer-nav must render advanced card');
  assert.ok(drawerNav.includes('FITUR LENGKAP & ADVANCED'), 'wablast-drawer-nav must display advanced feature tag');

  // 2. Drawer footer link updated to official web dashboard
  assert.ok(drawerNav.includes('href="https://wablast.mikro.co.id/"'), 'Drawer footer web link must point to https://wablast.mikro.co.id/');
  assert.ok(!drawerNav.includes('href="http://localhost:8000"'), 'Drawer footer must not point to localhost');

  // 3. Quick menu and popup integration
  assert.ok(cs.includes('https://wablast.mikro.co.id/'), 'content-script quick menu must include advanced web dashboard link');
  assert.ok(popupHtml.includes('https://wablast.mikro.co.id/'), 'popup.html must include advanced web dashboard link');

  // 4. CSS styling for advanced card and section divider
  assert.ok(css.includes('.wablast-advanced-card'), 'wablast-theme.css must style advanced card');
  assert.ok(css.includes('.wablast-settings-section-divider'), 'wablast-theme.css must style section divider');
});

test('SPEC-001 Seam 17: Fix Extension Action Popup navigation, eliminate double active highlight, and handle dynamic route sync', () => {
  const popupHtml = fs.readFileSync(path.join(EXT_DIR, 'www/popup.html'), 'utf8');
  const cs = fs.readFileSync(path.join(EXT_DIR, 'content-script.js'), 'utf8');
  const drawerNav = fs.readFileSync(path.join(EXT_DIR, 'www/assets/wablast-drawer-nav.js'), 'utf8');
  const myExtBase = path.join(__dirname, '../../../WA-GATEWAY-extension/my-extension');
  const myExtPopup = fs.readFileSync(path.join(myExtBase, 'www/popup.html'), 'utf8');
  const myExtCs = fs.readFileSync(path.join(myExtBase, 'content-script.js'), 'utf8');
  const myExtDrawerNav = fs.readFileSync(path.join(myExtBase, 'www/assets/wablast-drawer-nav.js'), 'utf8');

  // 1. No hardcoded .active highlight causing double green pill bug & Manifest V3 CSP compliance
  assert.ok(!popupHtml.includes('class="wablast-item active"'), 'popup.html must not hardcode active class on any item');
  assert.ok(!popupHtml.includes('style="color:#00a884;background:rgba(0,168,132,0.08)'), 'popup.html must not give fake active background to external link');
  assert.ok(popupHtml.includes('wablast-item-external'), 'popup.html must use dedicated external item styling');
  assert.ok(popupHtml.includes('wablast-ext-badge featured'), 'popup.html must show neat Web ↗ badge for web dashboard');
  assert.ok(popupHtml.includes('<script src="popup.js"></script>'), 'popup.html must load external popup.js for MV3 CSP compliance');
  assert.ok(!popupHtml.includes('<script>'), 'popup.html must not contain inline scripts that get blocked by MV3 CSP');

  const popupJs = fs.readFileSync(path.join(EXT_DIR, 'www/popup.js'), 'utf8');
  assert.ok(popupJs.includes('addEventListener("click"'), 'popup.js must attach click listeners to menu items');

  // 2. Dynamic drawer status sync
  assert.ok(popupJs.includes('GET_DRAWER_STATUS'), 'popup.js must query GET_DRAWER_STATUS on init');
  assert.ok(cs.includes('GET_DRAWER_STATUS'), 'content-script.js must respond to GET_DRAWER_STATUS');
  assert.ok(cs.includes('WABLAST_NAVIGATE'), 'content-script.js must post WABLAST_NAVIGATE to drawer iframe');
  assert.ok(drawerNav.includes('WABLAST_NAVIGATE'), 'wablast-drawer-nav.js must listen to WABLAST_NAVIGATE');

  // 3. Robust messaging and recovery
  assert.ok(popupJs.includes('chrome.scripting.executeScript'), 'popup.js must re-inject content-script if connection dropped');
  assert.ok(popupJs.includes('wablast_pending_route'), 'popup.js must save pending route if WA Web tab is not open');
  assert.ok(cs.includes('wablast_pending_route'), 'content-script.js must restore pending route on mount');

  // 4. Verification that files are mirrored to my-extension
  assert.ok(fs.existsSync(path.join(myExtBase, 'www/popup.js')), 'my-extension must have popup.js');
  assert.ok(!myExtPopup.includes('class="wablast-item active"'), 'my-extension popup.html must not hardcode active class');
  assert.ok(myExtCs.includes('GET_DRAWER_STATUS'), 'my-extension content-script must handle GET_DRAWER_STATUS');
  assert.ok(myExtDrawerNav.includes('WABLAST_NAVIGATE'), 'my-extension wablast-drawer-nav must handle WABLAST_NAVIGATE');
});




