<?php
/**
 * Single Post Template
 *
 * @package macoffice
 */

get_header();
get_template_part( 'template-parts/hero-image' );
get_template_part( 'template-parts/components/breadcrumbs' );
?>

<main id="primary" class="site-main">
<div class="container">
<div class="single-post-layout">

<?php while ( have_posts() ) : the_post(); ?>

    <article id="post-<?php the_ID(); ?>" <?php post_class( 'single-post' ); ?>>

        <?php
        $hero         = function_exists( 'media_lab_get_hero_image' ) ? media_lab_get_hero_image() : null;
        $has_hero     = ! empty( $hero );
        $has_thumb    = ! $has_hero && has_post_thumbnail();

        // Inhalt teilen: Text vor der ersten H2 steht neben dem Beitragsbild, ab der ersten H2 in voller Container-Breite
        [ $content_intro, $content_full ] = macoffice_split_post_content();
        ?>

        <?php /* ── Layout: bei vorhandenem Beitragsbild steht das Bild links neben Intro UND Inhalt ─────── */ ?>
        <div class="single-post__layout<?php echo $has_thumb ? ' single-post__layout--has-image' : ''; ?><?php echo '' !== $content_full ? ' single-post__layout--split' : ''; ?>">

        <?php /* ── Beitragsbild (nur ohne Hero): im Originalformat, nie zugeschnitten ─────── */ ?>
        <?php if ( $has_thumb ) : ?>
        <figure class="single-post__featured-image">
            <?php the_post_thumbnail( 'large', [
                'class'          => 'single-post__featured-img',
                'loading'        => 'eager',
                'fetchpriority'  => 'high',
                'sizes'          => '(min-width: 992px) 480px, 100vw',
            ] ); ?>
            <?php
            $caption = get_the_post_thumbnail_caption();
            if ( $caption ) :
            ?>
            <figcaption class="single-post__featured-caption"><?php echo esc_html( $caption ); ?></figcaption>
            <?php endif; ?>
        </figure>
        <?php endif; ?>

        <div class="single-post__main">

        <?php /* ── Intro: Kategorien, Titel, Meta ─────── */ ?>
        <div class="single-post__intro">

        <?php /* ── Header ────────────────────────────────────────────────── */ ?>
        <header class="single-post__header">

            <?php /* Kategorien */ ?>
            <?php
            $cats = get_the_category();
            if ( $cats ) :
            ?>
            <div class="single-post__categories">
                <?php foreach ( $cats as $cat ) : ?>
                <a class="single-post__category" href="<?php echo esc_url( get_category_link( $cat->term_id ) ); ?>">
                    <?php echo esc_html( $cat->name ); ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php /* Titel – nur wenn kein Hero-Bild aktiv */ ?>
            <?php if ( ! $has_hero ) : ?>
            <h1 class="single-post__title"><?php the_title(); ?></h1>
            <?php endif; ?>

            <?php /* Meta-Zeile */ ?>
            <div class="single-post__meta">
                <?php /* Avatar + Autor */ ?>
                <div class="single-post__author-info">
                    <?php echo get_avatar( get_the_author_meta( 'ID' ), 36, '', get_the_author(), [ 'class' => 'single-post__avatar' ] ); ?>
                    <a class="single-post__author-name"
                       href="<?php echo esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ); ?>">
                        <?php the_author(); ?>
                    </a>
                </div>

                <span class="single-post__meta-sep" aria-hidden="true">·</span>

                <time class="single-post__date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>">
                    <?php echo esc_html( get_the_date() ); ?>
                </time>

                <?php if ( get_the_modified_date() !== get_the_date() ) : ?>
                <span class="single-post__meta-sep" aria-hidden="true">·</span>
                <span class="single-post__updated">
                    <?php printf( esc_html__( 'Aktualisiert: %s', 'macoffice' ), get_the_modified_date() ); ?>
                </span>
                <?php endif; ?>

                <?php /* Lesezeit */ ?>
                <?php
                $word_count  = str_word_count( wp_strip_all_tags( get_the_content() ) );
                $read_time   = max( 1, (int) round( $word_count / 200 ) );
                ?>
                <span class="single-post__meta-sep" aria-hidden="true">·</span>
                <span class="single-post__read-time">
                    <?php printf( esc_html__( '%d Min. Lesezeit', 'macoffice' ), $read_time ); ?>
                </span>
            </div>

        </header>

        </div><!-- .single-post__intro -->

        <?php /* ── Inhalt: Teil vor der ersten H2 (neben dem Beitragsbild) ─────── */ ?>
        <?php if ( '' !== trim( $content_intro ) ) : ?>
        <div class="single-post__content entry-content">
            <?php echo $content_intro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the_content-gefiltert ?>

            <?php if ( '' === $content_full ) { macoffice_post_page_links(); } ?>
        </div>
        <?php endif; ?>

        </div><!-- .single-post__main -->
        </div><!-- .single-post__layout -->

        <?php /* ── Inhalt ab der ersten H2: volle Container-Breite ─────── */ ?>
        <?php if ( '' !== $content_full ) : ?>
        <div class="single-post__content single-post__content--full entry-content">
            <?php echo $content_full; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the_content-gefiltert ?>

            <?php macoffice_post_page_links(); ?>
        </div>
        <?php endif; ?>

        <?php /* ── Tags ─────────────────────────────────────────────────── */ ?>
        <?php
        $tags = get_the_tags();
        if ( $tags ) :
        ?>
        <footer class="single-post__tags">
            <span class="single-post__tags-label"><?php esc_html_e( 'Tags:', 'macoffice' ); ?></span>
            <?php foreach ( $tags as $tag ) : ?>
            <a class="single-post__tag" href="<?php echo esc_url( get_tag_link( $tag->term_id ) ); ?>">
                <?php echo esc_html( $tag->name ); ?>
            </a>
            <?php endforeach; ?>
        </footer>
        <?php endif; ?>

    </article>

    <?php /* ── Autor-Box ───────────────────────────────────────────────────── */ ?>
    <?php
    $author_id   = get_the_author_meta( 'ID' );
    $author_bio  = get_the_author_meta( 'description' );
    if ( $author_bio ) :
    ?>
    <aside class="author-box">
        <?php echo get_avatar( $author_id, 80, '', get_the_author(), [ 'class' => 'author-box__avatar' ] ); ?>
        <div class="author-box__content">
            <p class="author-box__label"><?php esc_html_e( 'Über den Autor', 'macoffice' ); ?></p>
            <p class="author-box__name">
                <a href="<?php echo esc_url( get_author_posts_url( $author_id ) ); ?>">
                    <?php the_author(); ?>
                </a>
            </p>
            <p class="author-box__bio"><?php echo esc_html( $author_bio ); ?></p>
        </div>
    </aside>
    <?php endif; ?>

    <?php /* ── Post-Navigation ─────────────────────────────────────────────── */ ?>
    <?php
    $prev = get_previous_post();
    $next = get_next_post();

    if ( $prev || $next ) :
    ?>
    <nav class="post-nav" aria-label="<?php esc_attr_e( 'Beitragsnavigation', 'macoffice' ); ?>">
        <?php if ( $prev ) : ?>
        <a class="post-nav__item post-nav__item--prev" href="<?php echo esc_url( get_permalink( $prev ) ); ?>">
            <span class="post-nav__direction"><?php esc_html_e( 'Zum vorherigen Beitrag', 'macoffice' ); ?></span>
            <span class="post-nav__title"><span class="post-nav__title-text"><?php echo esc_html( get_the_title( $prev ) ); ?></span></span>
        </a>
        <?php endif; ?>
        <?php if ( $next ) : ?>
        <a class="post-nav__item post-nav__item--next" href="<?php echo esc_url( get_permalink( $next ) ); ?>">
            <span class="post-nav__direction"><?php esc_html_e( 'Zum nächsten Beitrag', 'macoffice' ); ?></span>
            <span class="post-nav__title"><span class="post-nav__title-text"><?php echo esc_html( get_the_title( $next ) ); ?></span></span>
        </a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>

    <?php /* ── Kommentare ──────────────────────────────────────────────────── */ ?>
    <?php if ( comments_open() || get_comments_number() ) : ?>
    <div class="single-post__comments">
        <?php comments_template(); ?>
    </div>
    <?php endif; ?>

<?php endwhile; ?>

</div><!-- .single-post-layout -->
</div><!-- .container -->
</main>

<?php get_footer(); ?>
