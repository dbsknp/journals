<?php
$jn = setting('journal_name', 'Journal');
$logo = setting('journal_logo');
$menu = menu_tree();
$og = setting('seo_default_og_image');
$issn = array_filter(['ISSN (Print): ' . setting('issn_print'), 'E-ISSN: ' . setting('issn_online')], function ($x) { return substr($x, -2) !== ': ' && !preg_match('/: $/', $x); });
$lang = setting('journal_language', 'en');
?><!doctype html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?: $jn) ?></title>
<?php if ($description) echo '<meta name="description" content="' . e($description) . '">' . "\n"; ?>
<meta name="robots" content="<?= e($robots) ?>">
<?php if ($canonical && strpos($head, 'rel="canonical"') === false) echo '<link rel="canonical" href="' . e($canonical) . '">' . "\n"; ?>
<?php if (setting('google_site_verification')) echo '<meta name="google-site-verification" content="' . e(setting('google_site_verification')) . '">' . "\n"; ?>
<?php if (setting('seo_keywords') && !empty($isHome)) echo '<meta name="keywords" content="' . e(setting('seo_keywords')) . '">' . "\n"; ?>
<?php if (strpos($head, 'og:title') === false) {
    echo '<meta property="og:type" content="website"><meta property="og:site_name" content="' . e($jn) . '"><meta property="og:title" content="' . e($title) . '">';
    if ($description) echo '<meta property="og:description" content="' . e($description) . '">';
    if ($canonical) echo '<meta property="og:url" content="' . e($canonical) . '">';
    if ($og) echo '<meta property="og:image" content="' . e(upload_url($og)) . '">';
    echo "\n";
} ?>
<?php $fav = setting('site_favicon') ?: $logo; if ($fav) echo '<link rel="icon" href="' . e(upload_url($fav)) . '">' . "\n"; ?>
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<style>:root{--logo-h:<?= max(24, min(120, (int)setting('header_logo_height', '56'))) ?>px<?php foreach (['header_bg_color' => '--header-bg', 'menu_bg_color' => '--menu-bg', 'menu_text_color' => '--menu-fg', 'issn_hover_color' => '--issn-hover', 'footer_bg_color' => '--footer-bg', 'footer_text_color' => '--footer-fg', 'toc_title_color' => '--toc-title', 'toc_title_hover_color' => '--toc-title-hover'] as $k => $var) echo ';' . $var . ':' . e(theme_color($k, color_defaults()[$k])); ?>}</style>
<?= $head ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
  <div class="wrap header-inner">
    <?php if ($logo): ?><a href="<?= e(url('')) ?>" class="logo"><img src="<?= e(upload_url($logo)) ?>" alt="<?= e($jn) ?> logo" decoding="async" fetchpriority="high"></a><?php endif; ?>
    <div class="brand<?= intro_autofit() ? ' brand-fit' : '' ?>">
      <a href="<?= e(url('')) ?>" class="brand-title<?= intro_autofit() ? ' bt-' . name_tier($jn) : '' ?>"><?= e($jn) ?></a>
      <?php $issnShow = setting('issn_print') ?: setting('issn_online'); ?>
      <?php if ($issnShow || setting('header_tagline')): ?><div class="brand-short"><?php if ($issnShow): ?>ISSN: <?php if (preg_match('/^\d{4}-\d{3}[\dXx]$/', $issnShow)): ?><a class="issn-link" href="https://portal.issn.org/resource/ISSN/<?= e(strtoupper($issnShow)) ?>" target="_blank" rel="noopener" title="Open in the ISSN Portal"><?= e($issnShow) ?></a><?php else: echo e($issnShow); endif; endif; ?><?= setting('header_tagline') ? '<span class="tagline">' . e(setting('header_tagline')) . '</span>' : '' ?></div><?php endif; ?>
      <div class="badges">
        <?php if (setting('header_show_oa', '1') !== '0'): ?><span class="pill pill-ok">Open Access</span><?php endif; ?><?php if (setting('header_show_peer', '1') !== '0'): ?><span class="pill">Peer Reviewed</span><?php endif; ?>
        <?php if ((setting('header_doi_text') || setting('doi_prefix')) && setting('header_show_doi', '1') !== '0'): ?><span class="pill">DOI: <?= e(setting('header_doi_text') ?: setting('doi_prefix')) ?></span><?php endif; ?><?php foreach (setting_lines('header_extra_badges', []) as $__b): $__p = array_map('trim', explode('|', $__b, 2)); if ($__p[0] === '') continue; if (isset($__p[1]) && preg_match('~^(https?://|/)~i', $__p[1])): ?><a class="pill" href="<?= e($__p[1]) ?>" style="text-decoration:none"><?= e($__p[0]) ?></a><?php else: ?><span class="pill"><?= e($__p[0]) ?></span><?php endif; endforeach; ?>
      </div>
    </div>
  </div>
</header>
<nav class="site-nav" aria-label="Main">
  <div class="wrap">
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="menu">Menu ☰</button>
    <ul id="menu" class="menu">
      <?php foreach ($menu as $m): $has = !empty($m['children']); ?>
        <li class="<?= $has ? 'has-sub' : '' ?>">
          <a href="<?= e(menu_href($m)) ?>"<?= $m['open_new'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($m['label']) ?><?= $has ? ' ▾' : '' ?></a>
          <?php if ($has): ?><ul class="sub">
            <?php foreach ($m['children'] as $c): ?><li><a href="<?= e(menu_href($c)) ?>"<?= $c['open_new'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($c['label']) ?></a></li><?php endforeach; ?>
          </ul><?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php $oj = our_journals_list(); if ($oj): ?>
        <li class="has-sub oj-tab">
          <a href="#" aria-haspopup="true" aria-expanded="false"><?= e(setting('our_journals_label', 'Our Journals')) ?> ▾</a>
          <ul class="sub">
            <?php foreach ($oj as $j): ?><li><a href="<?= e($j['url']) ?>"<?= $j['open_new'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($j['name']) ?></a></li><?php endforeach; ?>
          </ul>
        </li>
      <?php endif; ?>
    </ul>
  </div>
</nav>
<?= journal_banner_html() ?>
<main id="main" class="wrap">
<?php if ($crumbs): ?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('')) ?>">Home</a>
<?php foreach ($crumbs as $c): ?> <span>›</span> <?php if ($c[1]) echo '<a href="' . e($c[1]) . '">' . e($c[0]) . '</a>'; else echo '<span>' . e($c[0]) . '</span>'; endforeach; ?></nav>
<?php endif; ?>
<?= $content ?>
</main>
<footer class="site-footer">
  <div class="wrap footer-3">
    <div class="fcol">
      <h4><?= e($jn) ?></h4>
      <?php if (setting('copyright_statement')): ?><p><?= e(setting('copyright_statement')) ?></p><?php endif; ?>
      <?php if (setting('license_name')): ?><p>License: <?php if (setting('license_url')): ?><a href="<?= e(setting('license_url')) ?>" rel="license noopener"><?= e(setting('license_name')) ?></a><?php else: echo e(setting('license_name')); endif; ?></p><?php endif; ?>
      <?php if (setting('footer_text')): ?><p><?= e(setting('footer_text')) ?></p><?php endif; ?>
    </div>
    <div class="fcol">
      <h4>Quick Links</h4>
      <ul class="flinks">
      <?php $ql = [];
        foreach ($menu as $m) { if ($m['link_type'] === 'url' && $m['link_value'] === '#') { foreach ($m['children'] as $c) $ql[] = $c; } else { $ql[] = $m; } }
        foreach (array_slice($ql, 0, 14) as $m): ?><li><a href="<?= e(menu_href($m)) ?>"<?= $m['open_new'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($m['label']) ?></a></li><?php endforeach; ?>
      </ul>
    </div>
    <?php $fr = trim(footer_right_html()); if ($fr !== ''): ?><div class="fcol fcol-right"><?= preg_replace('~<img\b(?![^>]*\bloading=)~i', '<img loading="lazy"', clean_html($fr)) ?></div><?php endif; ?>
  </div>
</footer>
<?php $wa = preg_replace('/\D+/', '', setting('whatsapp_number'));
if (setting('whatsapp_enabled', '0') === '1' && strlen($wa) >= 8):
    $wmsg = str_replace('{journal}', $jn, trim(setting('whatsapp_message')) !== '' ? setting('whatsapp_message') : 'Hello, I am interested in {journal}. Can you please provide more details?'); ?>
<a class="wa-float wa-<?= setting('whatsapp_side') === 'left' ? 'left' : 'right' ?>" href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode($wmsg)) ?>" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp" title="Chat with us on WhatsApp"><svg viewBox="0 0 24 24" width="30" height="30" aria-hidden="true"><path fill="#fff" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a>
<?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
