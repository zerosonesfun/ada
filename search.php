<?php
/**
 * Ada Theme - Search Results Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check if we're on an ATS page - if so, don't use this template
$ats_page = get_query_var( 'ada_ats_page' );
if ( ! empty( $ats_page ) ) {
	return;
}

get_header();
?>

<div class="site-main-wrapper">
	<aside class="site-sidebar" role="complementary">
		<?php
		if ( is_active_sidebar( 'sidebar-1' ) ) {
			dynamic_sidebar( 'sidebar-1' );
		}
		?>
	</aside>
	
	<main id="main-content" class="blog-main" role="main">
		<?php if ( have_posts() ) : ?>
			<header class="page-header">
				<h1 class="page-title">
					<?php
					printf(
						/* translators: %s: Search query. */
						esc_html__( 'Search Results for: %s', 'ada-theme' ),
						'<span>' . esc_html( get_search_query() ) . '</span>'
					);
					?>
				</h1>
			</header>

			<div class="posts-container">
				<?php
				while ( have_posts() ) {
					the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'blog-post' ); ?>>
						<header class="entry-header">
							<?php
							the_title( '<h2 class="entry-title"><a href="' . esc_url( get_permalink() ) . '" rel="bookmark">', '</a></h2>' );
							?>
							<div class="entry-meta">
								<span class="posted-on">
									<?php
									printf(
										'<time class="entry-date published" datetime="%1$s">%2$s</time>',
										esc_attr( get_the_date( DATE_W3C ) ),
										esc_html( get_the_date() )
									);
									?>
								</span>
								<span class="byline">
									<?php
									printf(
										/* translators: %s: Author name. */
										esc_html_x( 'by %s', 'post author', 'ada-theme' ),
										'<span class="author vcard"><a class="url fn n" href="' . esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ) . '">' . esc_html( get_the_author() ) . '</a></span>'
									);
									?>
								</span>
							</div>
						</header>

						<?php if ( has_post_thumbnail() ) : ?>
							<div class="post-thumbnail">
								<a href="<?php the_permalink(); ?>">
									<?php the_post_thumbnail( 'large' ); ?>
								</a>
							</div>
						<?php endif; ?>

						<div class="entry-content">
							<?php the_excerpt(); ?>
							<p class="read-more">
								<a href="<?php the_permalink(); ?>" class="more-link">
									<?php esc_html_e( 'Read more &raquo;', 'ada-theme' ); ?>
								</a>
							</p>
						</div>
					</article>
					<?php
				}
				?>
			</div>

			<?php
			the_posts_pagination(
				array(
					'mid_size'  => 2,
					'prev_text' => esc_html__( '&laquo; Previous', 'ada-theme' ),
					'next_text' => esc_html__( 'Next &raquo;', 'ada-theme' ),
				)
			);
			?>
		<?php else : ?>
			<section class="no-results not-found">
				<header class="page-header">
					<h1 class="page-title"><?php esc_html_e( 'Nothing Found', 'ada-theme' ); ?></h1>
				</header>
				<div class="page-content">
					<p><?php esc_html_e( 'Sorry, but nothing matched your search terms. Please try again with some different keywords.', 'ada-theme' ); ?></p>
					<?php get_search_form(); ?>
				</div>
			</section>
		<?php endif; ?>
	</main>
</div>

<?php
get_footer();

