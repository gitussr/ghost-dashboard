<?php
/**
 * Holding page for maintenance / coming-soon mode.
 *
 * @var string $headline
 * @var string $message
 * @var string $fonts
 * @var bool   $maintenance
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $headline . ' · ' . get_bloginfo( 'name' ) ); ?></title>
<style>
@font-face{font-family:"GW Mono";src:url(<?php echo esc_url( $fonts . 'jetbrains-mono.woff2' ); ?>) format("woff2");font-weight:100 800;font-display:swap}
@font-face{font-family:"GW Serif";src:url(<?php echo esc_url( $fonts . 'newsreader.woff2' ); ?>) format("woff2");font-weight:200 800;font-display:swap}
*{box-sizing:border-box}
html,body{height:100%;margin:0}
body{display:grid;place-items:center;padding:24px;background:#ffffff;color:#4a4a64;font:12px/1.6 "GW Mono",ui-monospace,Consolas,monospace;font-feature-settings:"zero" 1;
background-image:radial-gradient(rgba(21,21,60,.08) 1px,transparent 1px);background-size:18px 18px}
.box{position:relative;width:min(560px,100%);padding:48px 44px 40px;background:#fff;border:1px solid #e2e2ee}
.box:before,.box:after,.box i:before,.box i:after{content:"";position:absolute;width:10px;height:10px;border:0 solid #15152a}
.box:before{top:-1px;left:-1px;border-top-width:1px;border-left-width:1px}
.box:after{top:-1px;right:-1px;border-top-width:1px;border-right-width:1px}
.box i:before{bottom:-1px;left:-1px;border-bottom-width:1px;border-left-width:1px}
.box i:after{bottom:-1px;right:-1px;border-bottom-width:1px;border-right-width:1px}
.eyebrow{margin:0 0 18px;font-size:10px;letter-spacing:.2em;text-transform:uppercase;color:#8b8ba4}
.eyebrow b{color:#1B7462;font-weight:500}
.eyebrow span{display:inline-block;width:.6em;height:1.1em;margin-left:6px;vertical-align:-.2em;background:#2EC2A4;animation:b 1.1s steps(1) infinite}
@keyframes b{50%{opacity:0}}
h1{margin:0 0 14px;font:400 clamp(36px,6.5vw,54px)/1.02 "GW Serif",Georgia,"Times New Roman",serif;letter-spacing:-.025em;color:#15152a}
.msg{margin:0;font-size:12px;color:#4a4a64}
.foot{margin:32px 0 0;padding-top:16px;border-top:1px solid #e2e2ee;font-size:10px;letter-spacing:.1em;text-transform:uppercase;color:#8b8ba4}
@media (prefers-reduced-motion:reduce){.eyebrow span{animation:none}}
</style>
</head>
<body>
	<main class="box"><i aria-hidden="true"></i>
		<p class="eyebrow"><b>//</b> <?php echo $maintenance ? esc_html__( 'Status · maintenance', 'ghost-dashboard' ) : esc_html__( 'Status · coming soon', 'ghost-dashboard' ); ?><span aria-hidden="true"></span></p>
		<h1><?php echo esc_html( $headline ); ?></h1>
		<div class="msg"><?php echo wp_kses_post( wpautop( $message ) ); ?></div>
		<p class="foot"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
	</main>
</body>
</html>
