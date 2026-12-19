<?php
/** AngResham — Legal page top wrapper. Page sets $legal_title, optional $legal_updated, or $legal_sub to replace the "Last updated" line (Contact, FAQ). */
require_once __DIR__ . '/../config/config.php';
$legal_title   = $legal_title ?? 'Legal';
$legal_updated = $legal_updated ?? '2 December 2026';
$page_title     = $legal_title . ' — AngResham';
// Each page gets its own search-result description (a page can still set $page_desc itself)
$page_desc      = $page_desc ?? ([
    'Contact Us'                          => 'Contact AngResham for help choosing a saree, order updates, returns or bulk enquiries — phone, email and a quick message form.',
    'Shipping Policy'                     => 'How AngResham ships sarees across India: delivery times, shipping charges, free shipping threshold, tracking and what to do if a parcel is late.',
    'Cancellation, Return & Refund Policy' => 'How to cancel an AngResham order, return a saree and get your refund: time limits, condition rules, refund methods and timelines.',
    'Privacy Policy'                      => 'How AngResham collects, uses and protects your personal data, who we share it with, and how to access, correct or delete it.',
    'Terms & Conditions'                  => 'The terms that apply when you use the AngResham website and buy sarees from us: orders, pricing, payment, delivery and liability.',
    'Cookie Policy'                       => 'The few cookies and browser storage AngResham uses, why each is needed, and how to change your choice at any time.',
][$legal_title] ?? null);
$page_css       = [url('legal/legal.css')];
$active_nav     = '';
$header_variant = 'title';
$header_title   = $legal_title;
$biz = business_info();
// "AngResham (Legal name)" when a registered name is set, else just the brand
$bizName = $biz['legal_name'] !== '' && stripos($biz['legal_name'], $biz['brand']) === false ? $biz['brand'] . ' (' . $biz['legal_name'] . ')' : ($biz['legal_name'] ?: $biz['brand']);
require_once ROOT_PATH . '/includes/header.php';

$ph_title   = $legal_title;
$ph_eyebrow = 'AngResham';
$ph_sub     = $legal_sub ?? ('Last updated: ' . $legal_updated);
$ph_crumbs  = [$legal_title => null];
$ph_compact = true;
include ROOT_PATH . '/includes/page-hero.php';
?>
<section class="section">
    <div class="container legal-wrap">
        <div class="legal-body">
