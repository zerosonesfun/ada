<?php
/**
 * Ada Theme - Blog Index Template
 *
 * The main template file for displaying blog posts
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
	// This shouldn't happen as ATS pages use their own templates,
	// but just in case, let WordPress handle it
	return;
}

get_header();
?>

<div class="site-main-wrapper">
	<aside class="site-sidebar" role="complementary">
		<?php
		if ( is_active_sidebar( 'sidebar-1' ) ) {
			dynamic_sidebar( 'sidebar-1' );
		} else {
			// Default sidebar content
			?>
			<div class="widget">
				<h2 class="widget-title"><?php esc_html_e( 'Navigation', 'ada-theme' ); ?></h2>
				<ul>
					<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'ada-theme' ); ?></a></li>
					<?php if ( is_user_logged_in() ) : ?>
						<li><a href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'Admin', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
				</ul>
			</div>
			<?php
		}
		?>
	</aside>
	
	<main id="main-content" class="blog-main" role="main">
		<?php if ( is_home() && ! is_front_page() ) : ?>
			<header class="page-header">
				<h1 class="page-title"><?php single_post_title(); ?></h1>
			</header>
		<?php endif; ?>

		<?php
		if ( have_posts() ) {
			?>
			<div class="posts-container">
				<?php
				// Start the Loop
				while ( have_posts() ) {
					the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'blog-post' ); ?>>
						<header class="entry-header">
							<?php
							if ( is_singular() ) {
								the_title( '<h1 class="entry-title">', '</h1>' );
							} else {
								the_title( '<h2 class="entry-title"><a href="' . esc_url( get_permalink() ) . '" rel="bookmark">', '</a></h2>' );
							}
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

						<?php if ( has_post_thumbnail() && ! is_singular() ) : ?>
							<div class="post-thumbnail">
								<a href="<?php the_permalink(); ?>">
									<?php the_post_thumbnail( 'large' ); ?>
								</a>
							</div>
						<?php endif; ?>

						<div class="entry-content">
							<?php
							if ( is_singular() ) {
								the_content();
								wp_link_pages(
									array(
										'before' => '<div class="page-links">' . esc_html__( 'Pages:', 'ada-theme' ),
										'after'  => '</div>',
									)
								);
							} else {
								the_excerpt();
								?>
								<p class="read-more">
									<a href="<?php the_permalink(); ?>" class="more-link">
										<?php esc_html_e( 'Read more &raquo;', 'ada-theme' ); ?>
									</a>
								</p>
								<?php
							}
							?>
						</div>

						<?php if ( is_singular() && ( has_tag() || comments_open() || get_comments_number() ) ) : ?>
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
				}
				?>
			</div>

			<?php
			// Pagination
			the_posts_pagination(
				array(
					'mid_size'  => 2,
					'prev_text' => esc_html__( '&laquo; Previous', 'ada-theme' ),
					'next_text' => esc_html__( 'Next &raquo;', 'ada-theme' ),
				)
			);
			?>
			<?php
		} else {
			?>
			<section class="no-results not-found">
				<header class="page-header">
					<h1 class="page-title"><?php esc_html_e( 'Nothing here', 'ada-theme' ); ?></h1>
				</header>
				<div class="page-content">
					<p><?php esc_html_e( 'It looks like nothing was found at this location. Maybe try a search?', 'ada-theme' ); ?></p>
					<?php get_search_form(); ?>
				</div>
			</section>
			<?php
		}
		?>
	</main>
</div>

<?php
get_footer();

