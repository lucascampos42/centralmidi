<!DOCTYPE html>
<html class="ie lt-ie9" <?php language_attributes(); ?>> <![endif]-->
<html <?php language_attributes(); ?>> <!--<![endif]-->
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>"/>
	<link rel="profile" href="http://gmpg.org/xfn/11"/>
	<link rel="pingback" href="<?php bloginfo( 'pingback_url' ); ?>"/>

	<?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>

<div id="main-content" class="site-main custom-focused-checkout-main">

	<div id="main" class="page-wrapper box-shadow page-checkout custom-focused-checkout-wrapper">

		<div class="focused-checkout-logo text-center">
			<?php get_template_part( 'template-parts/header/partials/element', 'logo' ); ?>
		</div>

		<div class="container">
			<div class="top-divider full-width"></div>
		</div>

		<div class="focused-checkout-header pb">
			<?php wc_get_template( 'checkout/header.php' ); ?>
			<?php if ( is_cart() ) : ?>
				<div class="cm-palco-texto">
					<h1>Seu repertório</h1>
					<p>Ouça de novo, aumente o som e leve para a festa.</p>
				</div>
			<?php endif; ?>
			<div class="cm-palco-barras" aria-hidden="true">
				<?php
				// Alturas fixas em forma de onda, para o desenho ser sempre o mesmo.
				for ( $cm_i = 0; $cm_i < 72; $cm_i++ ) {
					$cm_altura = 30 + 32 * abs( sin( $cm_i * 0.42 ) ) + 34 * abs( sin( $cm_i * 1.7 + 1 ) );
					printf( '<i style="--h:%d%%;--t:%d"></i>', $cm_altura, ( $cm_i * 37 ) % 90 );
				}
				?>
			</div>
		</div>

		<div class="row">
			<div id="content" class="large-12 col" role="main">

				<?php while ( have_posts() ) : the_post(); ?>

					<?php wc_print_notices(); ?>
					<?php the_content(); ?>

				<?php endwhile; // end of the loop. ?>

			</div>
		</div>

	</div>

	<div class="focused-checkout-footer">
		<?php get_template_part( 'template-parts/footer/footer', 'absolute' ); ?>
	</div>

</div>

</div>

<?php wp_footer(); ?>

</body>
</html>
