(function () {
  var t = document.querySelector('.nav-toggle'), m = document.getElementById('menu');
  if (t && m) t.addEventListener('click', function () { var o = m.classList.toggle('open'); t.setAttribute('aria-expanded', o ? 'true' : 'false'); });
  function closeAll(except) {
    document.querySelectorAll('.has-sub.open').forEach(function (x) { if (x !== except) { x.classList.remove('open'); var l = x.firstElementChild; if (l) l.setAttribute('aria-expanded', 'false'); } });
  }
  document.querySelectorAll('.has-sub > a').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var li = a.parentNode, isOpen = li.classList.contains('open');
      if (a.getAttribute('href') === '#') {
        e.preventDefault(); closeAll(li);
        if (isOpen) li.classList.remove('open'); else li.classList.add('open');
        a.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
      } else if (window.innerWidth <= 860 && !isOpen) { e.preventDefault(); li.classList.add('open'); }
    });
  });
  document.addEventListener('click', function (e) { if (!(e.target.closest && e.target.closest('.has-sub'))) closeAll(null); });
})();

// Member photo missing on the server -> show the initial letter instead of a broken image
(function () {
  function fallback(i) { var d = document.createElement('div'); d.className = 'member-photo member-initial'; d.textContent = i.getAttribute('data-initial') || '?'; i.parentNode.replaceChild(d, i); }
  document.addEventListener('error', function (e) { var i = e.target; if (i && i.tagName === 'IMG' && i.classList.contains('member-photo')) fallback(i); }, true);
  document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('img.member-photo').forEach(function (i) { if (i.complete && i.naturalWidth === 0) fallback(i); }); });
})();

// Contact form: guess the country from the device's time zone / language (no location permission, nothing is sent anywhere)
(function () {
  var c = document.querySelector('#contact-country,#sub-country'); if (!c || c.value) return;
  var tz = {'Asia/Kolkata':'IN','Asia/Calcutta':'IN','Asia/Dhaka':'BD','Asia/Karachi':'PK','Asia/Kathmandu':'NP','Asia/Katmandu':'NP','Asia/Colombo':'LK','Asia/Thimphu':'BT','Indian/Maldives':'MV','Asia/Kabul':'AF',
    'Asia/Dubai':'AE','Asia/Riyadh':'SA','Asia/Qatar':'QA','Asia/Kuwait':'KW','Asia/Muscat':'OM','Asia/Bahrain':'BH','Asia/Baghdad':'IQ','Asia/Tehran':'IR','Asia/Jerusalem':'IL','Asia/Amman':'JO','Asia/Beirut':'LB','Asia/Damascus':'SY',
    'Europe/Istanbul':'TR','Asia/Singapore':'SG','Asia/Kuala_Lumpur':'MY','Asia/Bangkok':'TH','Asia/Ho_Chi_Minh':'VN','Asia/Saigon':'VN','Asia/Jakarta':'ID','Asia/Manila':'PH','Asia/Phnom_Penh':'KH','Asia/Yangon':'MM','Asia/Rangoon':'MM',
    'Asia/Shanghai':'CN','Asia/Hong_Kong':'HK','Asia/Taipei':'TW','Asia/Tokyo':'JP','Asia/Seoul':'KR','Asia/Ulaanbaatar':'MN','Asia/Tashkent':'UZ','Asia/Almaty':'KZ','Asia/Baku':'AZ','Asia/Tbilisi':'GE','Asia/Yerevan':'AM',
    'Africa/Lagos':'NG','Africa/Accra':'GH','Africa/Nairobi':'KE','Africa/Addis_Ababa':'ET','Africa/Dar_es_Salaam':'TZ','Africa/Kampala':'UG','Africa/Johannesburg':'ZA','Africa/Windhoek':'NA','Africa/Blantyre':'MW','Africa/Lusaka':'ZM','Africa/Harare':'ZW',
    'Africa/Cairo':'EG','Africa/Casablanca':'MA','Africa/Algiers':'DZ','Africa/Tunis':'TN','Africa/Khartoum':'SD','Africa/Dakar':'SN','Africa/Abidjan':'CI','Africa/Kinshasa':'CD','Africa/Luanda':'AO','Africa/Maputo':'MZ','Indian/Antananarivo':'MG','Indian/Mauritius':'MU',
    'Europe/London':'GB','Europe/Dublin':'IE','Europe/Paris':'FR','Europe/Berlin':'DE','Europe/Madrid':'ES','Europe/Lisbon':'PT','Europe/Rome':'IT','Europe/Amsterdam':'NL','Europe/Brussels':'BE','Europe/Zurich':'CH','Europe/Vienna':'AT','Europe/Stockholm':'SE',
    'Europe/Oslo':'NO','Europe/Copenhagen':'DK','Europe/Helsinki':'FI','Europe/Warsaw':'PL','Europe/Prague':'CZ','Europe/Budapest':'HU','Europe/Bucharest':'RO','Europe/Sofia':'BG','Europe/Athens':'GR','Europe/Kiev':'UA','Europe/Kyiv':'UA','Europe/Moscow':'RU',
    'America/New_York':'US','America/Chicago':'US','America/Denver':'US','America/Los_Angeles':'US','America/Phoenix':'US','America/Anchorage':'US','Pacific/Honolulu':'US','America/Toronto':'CA','America/Vancouver':'CA','America/Edmonton':'CA','America/Winnipeg':'CA','America/Halifax':'CA',
    'America/Mexico_City':'MX','America/Bogota':'CO','America/Lima':'PE','America/Santiago':'CL','America/Argentina/Buenos_Aires':'AR','America/Sao_Paulo':'BR','America/Caracas':'VE','America/Guatemala':'GT','America/Havana':'CU','America/Jamaica':'JM',
    'Australia/Sydney':'AU','Australia/Melbourne':'AU','Australia/Brisbane':'AU','Australia/Perth':'AU','Australia/Adelaide':'AU','Pacific/Auckland':'NZ','Pacific/Fiji':'FJ'};
  var region = '';
  try { region = tz[Intl.DateTimeFormat().resolvedOptions().timeZone] || ''; } catch (e) {}
  if (!region) { var langs = navigator.languages || [navigator.language || '']; for (var i = 0; i < langs.length && !region; i++) { var m = /[-_]([A-Za-z]{2})$/.exec(langs[i]); if (m) region = m[1].toUpperCase(); } }
  if (region && window.Intl && Intl.DisplayNames) {
    try { var n = new Intl.DisplayNames(['en'], {type: 'region'}).of(region); if (n && n !== region) c.value = n; } catch (e) {}
  }
})();

// References: Show More / Show Less
(function () {
  var b = document.getElementById('refs-toggle'), l = document.getElementById('refs-list');
  if (!b || !l) return;
  b.addEventListener('click', function () {
    var collapsed = l.classList.toggle('refs-collapsed');
    b.textContent = collapsed ? b.getAttribute('data-more') : b.getAttribute('data-less');
    b.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    if (collapsed) { var h = l.previousElementSibling || l; if (h.scrollIntoView) h.scrollIntoView({block: 'nearest', behavior: 'smooth'}); }
  });
})();
