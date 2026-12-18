<?php
/**
 * Ada Theme - Single Post Template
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
		<?php
		while ( have_posts() ) {
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'blog-post single-post' ); ?>>
				<header class="entry-header">
					<?php the_title( '<h1 class="entry-title">', '</h1>' ); ?>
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
						<?php if ( has_category() ) : ?>
							<span class="cat-links">
								<?php
								/* translators: Used between list items, there is a space after the comma. */
								esc_html_e( 'in ', 'ada-theme' );
								echo wp_kses_post( get_the_category_list( __( ', ', 'ada-theme' ) ) );
								?>
							</span>
						<?php endif; ?>
					</div>
				</header>

				<?php if ( has_post_thumbnail() ) : ?>
					<div class="post-thumbnail">
						<?php the_post_thumbnail( 'large' ); ?>
					</div>
				<?php endif; ?>

				<div class="entry-content">
					<?php
					the_content();
					wp_link_pages(
						array(
							'before' => '<div class="page-links">' . esc_html__( 'Pages:', 'ada-theme' ),
							'after'  => '</div>',
						)
					);
					?>
				</div>

				<?php if ( has_tag() || comments_open() || get_comments_number() ) : ?>
					<footer class="entry-footer">
						<?php if ( has_tag() ) : ?>
							<span class="tags-links">
								<?php
								/* translators: Used between list items, there is a space after the comma. */
								esc_html_e( 'Tagged ', 'ada-theme' );
								echo wp_kses_post( get_the_tag_list( '', __( ', ', 'ada-theme' ) ) );
								?>
							</span>
						<?php endif; ?>
						<?php if ( comments_open() || get_comments_number() ) : ?>
							<span class="comments-link">
								<?php
								comments_popup_link(
									esc_html__( 'Leave a comment', 'ada-theme' ),
									esc_html__( '1 Comment', 'ada-theme' ),
									esc_html__( '% Comments', 'ada-theme' )
								);
								?>
							</span>
						<?php endif; ?>
					</footer>
				<?php endif; ?>
			</article>

			<?php
			// Post navigation
			the_post_navigation(
				array(
					'prev_text' => '<span class="nav-subtitle">' . esc_html__( 'Previous:', 'ada-theme' ) . '</span> <span class="nav-title">%title</span>',
					'next_text' => '<span class="nav-subtitle">' . esc_html__( 'Next:', 'ada-theme' ) . '</span> <span class="nav-title">%title</span>',
				)
			);

			// If comments are open or we have at least one comment, load up the comment template.
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
		}
		?>
	</main>
</div>

<?php
get_footer();

