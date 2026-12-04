<?php
/** AngResham — Legal page top wrapper. Page sets $legal_title, optional $legal_updated, or $legal_sub to replace the "Last updated" line (Contact, FAQ). */
require_once __DIR__ . '/../config/config.php';
$legal_title   = $legal_title ?? 'Legal';
$legal_updated = $legal_updated ?? '2 December 2026';
$page_title     = $legal_title . ' — AngResham';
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
