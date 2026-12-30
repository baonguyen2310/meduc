<!DOCTYPE html>
<html lang="vi" data-meduc-theme-user="{$meduc_theme_state.customer_id|default:0}" data-meduc-theme-saved="{$meduc_theme_state.theme|default:'light'|escape}" csrf-token="{$this->getRequest()->getAttribute('csrfToken')|escape}">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$title_for_layout|escape}</title>
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/theme-init.js?v=20261113-account-theme"></script>
  <link href="/templates/{CODE_TEMPLATE}/assets/css/fonts.css" rel="stylesheet">
  {$this->element('layout/css')}
  <link href="/templates/{CODE_TEMPLATE}/assets/meduc-v2/header.css?v=20261218-sticky-network" rel="stylesheet">
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/header.js?v=20261218-sticky-network" defer></script>
  <link href="/templates/{CODE_TEMPLATE}/assets/meduc-v2/footer.css?v=20261218-footer-identity" rel="stylesheet">
  <link href="/templates/{CODE_TEMPLATE}/assets/meduc-v2/auth.css?v=20261110-google-profile" rel="stylesheet">
  <link href="/templates/{CODE_TEMPLATE}/assets/meduc-v2/course-price-cart.css?v=20261022-8" rel="stylesheet">
  <link href="/templates/{CODE_TEMPLATE}/assets/meduc-v2/course-pricing.css?v=20261221-plan-benefits" rel="stylesheet">
  {assign website_info value=$this->Setting->getWebsiteInfo()}
  <link rel="icon" href="{$this->Utilities->getWebsiteImageUrl($website_info.favicon)|escape}{if strpos($website_info.favicon, '/templates/app01/assets/meduc-v2/brand/meduc-') === 0}?v=20261112-logo-new{/if}">
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/csrf.js?v=20261230" defer></script>
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/auth.js?v=20261230-session-recovery" defer></script>
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/checkout-entry.js?v=20261110-commerce-access" defer></script>
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/course-price-cart.js?v=20261218-catalog-cards" defer></script>
  <script src="/bang-bao-gia/lien-ket.js" defer></script>
  <script src="/templates/{CODE_TEMPLATE}/assets/meduc-v2/course-pricing.js?v=20261221-plan-benefits" defer></script>
</head>
<body class="meduc-header-v2 mpr-body">
{$this->element('layout/header_v2')}
{$this->fetch('content')}
{$this->element('layout/footer_v2')}
{$this->element('layout/online_bonus')}
{$this->element('layout/modal')}
<input id="nh-data-init" type="hidden" value="{htmlentities($data_init|@json_encode)}">
{$this->element('layout/js')}
</body>
</html>
