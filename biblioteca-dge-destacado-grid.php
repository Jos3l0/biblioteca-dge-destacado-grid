<?php
/**
 * Plugin Name: Biblioteca DGE - Libro destacado y grid
 * Description: Bloque Gutenberg para mostrar un libro destacado del mes y una grilla alfabética de recursos seleccionados por categorías y etiquetas, con buscador AJAX en vivo y carrusel de recursos.
 * Version: 1.3.0
 * Author: Equipo Portal Educativo Gob. de Mendoza
 * License: GPL2+
 * Text Domain: biblioteca-dge-destacado-grid
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Biblioteca_DGE_Destacado_Grid {
    const VERSION              = '1.3.0';
    const BLOCK                = 'biblioteca-dge/destacado-grid';
    const REST_NS              = 'biblioteca-dge-destacado/v1';
    const REST_POST_PICKER     = '/post-picker';
    const REST_RESOURCES       = '/resources';
    const EDITOR_SCRIPT_HANDLE = 'biblioteca-dge-destacado-editor';
    const FRONT_SCRIPT_HANDLE  = 'biblioteca-dge-destacado-frontend';
    const FRONT_STYLE_HANDLE   = 'biblioteca-dge-destacado-frontend';
    const EDITOR_STYLE_HANDLE  = 'biblioteca-dge-destacado-editor';

    public function __construct() {
        add_action( 'init', array( $this, 'register_block' ) );
        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
    }

    public function register_block() {
        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }

        $base_url = plugin_dir_url( __FILE__ );

        wp_register_script(
            self::EDITOR_SCRIPT_HANDLE,
            $base_url . 'assets/js/editor.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-server-side-render', 'wp-api-fetch' ),
            self::VERSION,
            true
        );

        wp_localize_script(
            self::EDITOR_SCRIPT_HANDLE,
            'bibliotecaDgeDestacadoGrid',
            $this->get_editor_data()
        );

        wp_register_script(
            self::FRONT_SCRIPT_HANDLE,
            $base_url . 'assets/js/frontend.js',
            array(),
            self::VERSION,
            true
        );

        wp_localize_script(
            self::FRONT_SCRIPT_HANDLE,
            'bibliotecaDgeDestacadoGridFront',
            array(
                'restUrl' => esc_url_raw( rest_url( self::REST_NS . self::REST_RESOURCES ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
            )
        );

        wp_register_style(
            self::FRONT_STYLE_HANDLE,
            $base_url . 'assets/css/frontend.css',
            array(),
            self::VERSION
        );

        wp_register_style(
            self::EDITOR_STYLE_HANDLE,
            $base_url . 'assets/css/editor.css',
            array(),
            self::VERSION
        );

        register_block_type(
            self::BLOCK,
            array(
                'api_version'     => 2,
                'editor_script'   => self::EDITOR_SCRIPT_HANDLE,
                'editor_style'    => self::EDITOR_STYLE_HANDLE,
                'style'           => self::FRONT_STYLE_HANDLE,
                'view_script'     => self::FRONT_SCRIPT_HANDLE,
                'render_callback' => array( $this, 'render' ),
                'attributes'      => $this->get_block_attributes(),
            )
        );
    }

    public function register_rest_routes() {
        register_rest_route(
            self::REST_NS,
            self::REST_POST_PICKER,
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'rest_post_picker' ),
                'permission_callback' => static function () {
                    return current_user_can( 'edit_posts' );
                },
                'args'                => array(
                    'post_type' => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'category'  => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ),
                    'search'    => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'include'   => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ),
                    'per_page'  => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            self::REST_RESOURCES,
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'rest_resources' ),
                'permission_callback' => '__return_true',
                'args'                => array(
                    'attrs' => array(
                        'type'     => 'string',
                        'required' => true,
                    ),
                    'page'   => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ),
                    'search' => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    public function rest_post_picker( WP_REST_Request $request ) {
        $post_type = sanitize_key( (string) $request->get_param( 'post_type' ) );
        if ( ! $post_type || ! post_type_exists( $post_type ) ) {
            $post_type = 'post';
        }

        $include  = absint( $request->get_param( 'include' ) );
        $category = absint( $request->get_param( 'category' ) );
        $search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
        $requested_per_page = absint( $request->get_param( 'per_page' ) );
        $per_page           = $requested_per_page ? max( 1, min( 50, $requested_per_page ) ) : 30;

        $args = array(
            'post_type'              => $post_type,
            'post_status'            => 'publish',
            'posts_per_page'         => $per_page,
            'orderby'                => 'title',
            'order'                  => 'ASC',
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        );

        if ( $include ) {
            $args['p'] = $include;
        } else {
            if ( '' !== $search ) {
                $args['s'] = $search;
            }

            if ( $category ) {
                $args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                    array(
                        'taxonomy'         => 'category',
                        'field'            => 'term_id',
                        'terms'            => array( $category ),
                        'include_children' => true,
                        'operator'         => 'IN',
                    ),
                );
            }
        }

        $query = new WP_Query( $args );
        $items = array();

        foreach ( $query->posts as $post ) {
            $thumb = get_the_post_thumbnail_url( $post, 'thumbnail' );
            $items[] = array(
                'id'        => (int) $post->ID,
                'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
                'date'      => get_the_date( 'Y-m-d', $post ),
                'permalink' => get_permalink( $post ),
                'thumb'     => $thumb ? esc_url_raw( $thumb ) : '',
            );
        }

        wp_reset_postdata();

        return rest_ensure_response( array( 'items' => $items ) );
    }

    public function rest_resources( WP_REST_Request $request ) {
        $raw_attrs = (string) $request->get_param( 'attrs' );
        $decoded   = json_decode( wp_unslash( $raw_attrs ), true );

        if ( ! is_array( $decoded ) ) {
            return new WP_Error(
                'bdge_invalid_attributes',
                __( 'Configuración del bloque inválida.', 'biblioteca-dge-destacado-grid' ),
                array( 'status' => 400 )
            );
        }

        $atts          = $this->sanitize_attributes( $decoded );
        $featured_post = $this->get_featured_post( $atts );
        $uid           = 'bdge-' . $atts['blockUid'];
        $page_var      = $this->get_page_var( $atts['blockUid'] );
        $current_page  = max( 1, absint( $request->get_param( 'page' ) ) );
        $search        = sanitize_text_field( (string) $request->get_param( 'search' ) );
        $resources     = $this->query_resources( $atts, $featured_post, $current_page, $search );

        return rest_ensure_response(
            array(
                'html'        => $this->render_resources_inner( $atts, $resources, $page_var, $uid ),
                'total'       => (int) $resources['total'],
                'totalText'   => $this->get_total_text( (int) $resources['total'] ),
                'gridTotal'   => (int) $resources['grid_total'],
                'currentPage' => (int) $resources['current_page'],
                'maxPages'    => (int) $resources['max_pages'],
            )
        );
    }

    private function get_block_attributes() {
        return array(
            'blockUid'                 => array( 'type' => 'string', 'default' => '' ),
            'headingText'              => array( 'type' => 'string', 'default' => 'Biblioteca Digital' ),
            'introText'                => array( 'type' => 'string', 'default' => 'Libros y recursos para explorar nuevas historias, fortalecer la alfabetización y la cultura en cada etapa de la vida.' ),
            'showSearch'               => array( 'type' => 'boolean', 'default' => true ),
            'searchPlaceholder'        => array( 'type' => 'string', 'default' => 'Buscar recursos educativos...' ),
            'searchButtonText'         => array( 'type' => 'string', 'default' => 'Buscar' ),
            'postType'                 => array( 'type' => 'string', 'default' => 'post' ),
            'selectedCategoryIds'      => array( 'type' => 'array', 'default' => array() ),
            'selectedTagIds'           => array( 'type' => 'array', 'default' => array() ),
            'resourcesHeadingText'     => array( 'type' => 'string', 'default' => 'Recursos disponibles' ),
            'resourcesLimit'           => array( 'type' => 'number', 'default' => 0 ),
            'columns'                  => array( 'type' => 'number', 'default' => 4 ),
            'columnsTablet'            => array( 'type' => 'number', 'default' => 2 ),
            'columnsMobile'            => array( 'type' => 'number', 'default' => 1 ),
            'gap'                      => array( 'type' => 'number', 'default' => 22 ),
            'showFeatured'             => array( 'type' => 'boolean', 'default' => true ),
            'featuredLabel'            => array( 'type' => 'string', 'default' => 'Libro destacado del mes' ),
            'featuredPostId'           => array( 'type' => 'number', 'default' => 0 ),
            'featuredCategoryId'       => array( 'type' => 'number', 'default' => 0 ),
            'featuredNote'             => array( 'type' => 'string', 'default' => 'Selección del equipo DGE por su valor pedagógico y su contribución a la alfabetización.' ),
            'featuredButtonText'       => array( 'type' => 'string', 'default' => 'Leer online' ),
            'excludeFeaturedFromGrid'  => array( 'type' => 'boolean', 'default' => true ),
            'showImage'                => array( 'type' => 'boolean', 'default' => true ),
            'imageSize'                => array( 'type' => 'string', 'default' => 'medium_large' ),
            'featuredImageSize'        => array( 'type' => 'string', 'default' => 'medium_large' ),
            'showDate'                 => array( 'type' => 'boolean', 'default' => true ),
            'showExcerpt'              => array( 'type' => 'boolean', 'default' => true ),
            'excerptLength'            => array( 'type' => 'number', 'default' => 24 ),
            'showCategoryBadges'       => array( 'type' => 'boolean', 'default' => true ),
            'showTagBadges'            => array( 'type' => 'boolean', 'default' => false ),
            'openNewTab'               => array( 'type' => 'boolean', 'default' => false ),
            'noResultsText'            => array( 'type' => 'string', 'default' => 'No se encontraron recursos con la configuración seleccionada.' ),
        );
    }

    public function render( $attributes ) {
        $atts          = $this->sanitize_attributes( is_array( $attributes ) ? $attributes : array() );
        $featured_post = $this->get_featured_post( $atts );
        $uid           = 'bdge-' . $atts['blockUid'];
        $page_var      = $this->get_page_var( $atts['blockUid'] );
        $current_page  = $this->get_current_page( $page_var );
        $resources     = $this->query_resources( $atts, $featured_post, $current_page, '' );

        $classes = array( 'bdge-wrap' );
        $style   = sprintf(
            '--bdge-cols:%1$d;--bdge-cols-t:%2$d;--bdge-cols-m:%3$d;--bdge-gap:%4$dpx;--bdge-card-basis:calc((100%% - %5$dpx) / %1$d);--bdge-card-basis-t:calc((100%% - %6$dpx) / %2$d);--bdge-card-basis-m:calc((100%% - %7$dpx) / %3$d);',
            (int) $atts['columns'],
            (int) $atts['columnsTablet'],
            (int) $atts['columnsMobile'],
            (int) $atts['gap'],
            max( 0, ( (int) $atts['columns'] - 1 ) * (int) $atts['gap'] ),
            max( 0, ( (int) $atts['columnsTablet'] - 1 ) * (int) $atts['gap'] ),
            max( 0, ( (int) $atts['columnsMobile'] - 1 ) * (int) $atts['gap'] )
        );

        ob_start();
        ?>
        <section id="<?php echo esc_attr( $uid ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>">
            <?php if ( '' !== $atts['headingText'] || '' !== $atts['introText'] ) : ?>
                <header class="bdge-header">
                    <?php if ( '' !== $atts['headingText'] ) : ?>
                        <h2 class="bdge-heading"><?php echo esc_html( $atts['headingText'] ); ?></h2>
                    <?php endif; ?>
                    <?php if ( '' !== $atts['introText'] ) : ?>
                        <p class="bdge-intro"><?php echo esc_html( $atts['introText'] ); ?></p>
                    <?php endif; ?>
                </header>
            <?php endif; ?>

            <?php
            if ( $atts['showSearch'] ) {
                echo $this->render_search( $atts, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }

            if ( $atts['showFeatured'] && $featured_post ) {
                echo $this->render_featured( $atts, $featured_post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>

            <div class="bdge-resources-section">
                <?php if ( '' !== $atts['resourcesHeadingText'] ) : ?>
                    <div class="bdge-section-header">
                        <h3 class="bdge-section-title"><?php echo esc_html( $atts['resourcesHeadingText'] ); ?></h3>
                        <span class="bdge-total" data-bdge-total><?php echo esc_html( $this->get_total_text( (int) $resources['total'] ) ); ?></span>
                    </div>
                <?php endif; ?>

                <div
                    class="bdge-resources-dynamic"
                    data-bdge-resources
                    data-page="<?php echo esc_attr( $resources['current_page'] ); ?>"
                    data-attributes="<?php echo esc_attr( wp_json_encode( $this->get_ajax_attributes( $atts ) ) ); ?>"
                    aria-live="polite"
                >
                    <?php echo $this->render_resources_inner( $atts, $resources, $page_var, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    private function sanitize_attributes( array $attributes ) {
        $defaults = array();
        foreach ( $this->get_block_attributes() as $key => $schema ) {
            $defaults[ $key ] = $schema['default'];
        }

        $atts = wp_parse_args( $attributes, $defaults );

        $atts['blockUid']                = sanitize_key( (string) $atts['blockUid'] );
        if ( '' === $atts['blockUid'] ) {
            $atts['blockUid'] = substr( md5( wp_json_encode( $atts ) ), 0, 12 );
        }

        $atts['headingText']             = sanitize_text_field( (string) $atts['headingText'] );
        $atts['introText']               = sanitize_text_field( (string) $atts['introText'] );
        $atts['showSearch']              = (bool) $atts['showSearch'];
        $atts['searchPlaceholder']       = sanitize_text_field( (string) $atts['searchPlaceholder'] );
        $atts['searchButtonText']        = sanitize_text_field( (string) $atts['searchButtonText'] );
        $atts['postType']                = sanitize_key( (string) $atts['postType'] );
        $atts['postType']                = post_type_exists( $atts['postType'] ) ? $atts['postType'] : 'post';
        $atts['selectedCategoryIds']     = $this->clean_int_array( $atts['selectedCategoryIds'] );
        $atts['selectedTagIds']          = $this->clean_int_array( $atts['selectedTagIds'] );
        $atts['resourcesHeadingText']    = sanitize_text_field( (string) $atts['resourcesHeadingText'] );
        $atts['resourcesLimit']          = max( 0, min( 1000, absint( $atts['resourcesLimit'] ) ) );
        $atts['columns']                 = max( 1, min( 6, absint( $atts['columns'] ) ) );
        $atts['columnsTablet']           = max( 1, min( 4, absint( $atts['columnsTablet'] ) ) );
        $atts['columnsMobile']           = max( 1, min( 2, absint( $atts['columnsMobile'] ) ) );
        $atts['gap']                     = max( 0, min( 60, absint( $atts['gap'] ) ) );
        $atts['showFeatured']            = (bool) $atts['showFeatured'];
        $atts['featuredLabel']           = sanitize_text_field( (string) $atts['featuredLabel'] );
        $atts['featuredPostId']          = absint( $atts['featuredPostId'] );
        $atts['featuredCategoryId']      = absint( $atts['featuredCategoryId'] );
        $atts['featuredNote']            = sanitize_text_field( (string) $atts['featuredNote'] );
        $atts['featuredButtonText']      = sanitize_text_field( (string) $atts['featuredButtonText'] );
        $atts['excludeFeaturedFromGrid'] = (bool) $atts['excludeFeaturedFromGrid'];
        $atts['showImage']               = (bool) $atts['showImage'];
        $atts['imageSize']               = sanitize_key( (string) $atts['imageSize'] );
        $atts['featuredImageSize']       = sanitize_key( (string) $atts['featuredImageSize'] );
        $atts['showDate']                = (bool) $atts['showDate'];
        $atts['showExcerpt']             = (bool) $atts['showExcerpt'];
        $atts['excerptLength']           = max( 5, min( 80, absint( $atts['excerptLength'] ) ) );
        $atts['showCategoryBadges']      = (bool) $atts['showCategoryBadges'];
        $atts['showTagBadges']           = (bool) $atts['showTagBadges'];
        $atts['openNewTab']              = (bool) $atts['openNewTab'];
        $atts['noResultsText']           = sanitize_text_field( (string) $atts['noResultsText'] );

        if ( '' === $atts['imageSize'] ) {
            $atts['imageSize'] = 'medium_large';
        }

        if ( '' === $atts['featuredImageSize'] ) {
            $atts['featuredImageSize'] = 'medium_large';
        }

        return $atts;
    }

    private function get_featured_post( array $atts ) {
        if ( $atts['featuredPostId'] ) {
            $post = get_post( $atts['featuredPostId'] );
            if ( $post && $atts['postType'] === $post->post_type && 'publish' === $post->post_status ) {
                return $post;
            }
        }

        if ( $atts['featuredCategoryId'] ) {
            $query = new WP_Query(
                array(
                    'post_type'              => $atts['postType'],
                    'post_status'            => 'publish',
                    'posts_per_page'         => 1,
                    'orderby'                => 'title',
                    'order'                  => 'ASC',
                    'ignore_sticky_posts'    => true,
                    'no_found_rows'          => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                    'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                        array(
                            'taxonomy'         => 'category',
                            'field'            => 'term_id',
                            'terms'            => array( $atts['featuredCategoryId'] ),
                            'include_children' => true,
                            'operator'         => 'IN',
                        ),
                    ),
                )
            );

            $post = $query->posts ? $query->posts[0] : null;
            wp_reset_postdata();

            if ( $post ) {
                return $post;
            }
        }

        return null;
    }

    private function query_resources( array $atts, $featured_post, $paged, $search = '' ) {
        $per_page = $atts['resourcesLimit'] > 0 ? (int) $atts['resourcesLimit'] : -1;
        $paged    = max( 1, absint( $paged ) );
        $search   = sanitize_text_field( (string) $search );

        $display_total = $this->count_resources( $atts, null, $search );
        $grid_total    = $this->count_resources( $atts, $featured_post, $search );
        $max_pages     = $per_page > 0 ? max( 1, (int) ceil( $grid_total / $per_page ) ) : 1;

        if ( $per_page > 0 && $paged > $max_pages ) {
            $paged = $max_pages;
        }

        $args  = $this->get_resource_query_args( $atts, $featured_post, $per_page, $paged, false, $search );
        $query = new WP_Query( $args );
        $posts = $query->posts;

        wp_reset_postdata();

        return array(
            'posts'        => $posts,
            'total'        => $display_total,
            'grid_total'   => $grid_total,
            'current_page' => $paged,
            'max_pages'    => $max_pages,
            'search'       => $search,
        );
    }

    private function get_resource_query_args( array $atts, $featured_post, $per_page, $paged, $count_only, $search = '' ) {
        $tax_query = $this->get_resource_tax_query( $atts );
        $search    = sanitize_text_field( (string) $search );

        $args = array(
            'post_type'              => $atts['postType'],
            'post_status'            => 'publish',
            'posts_per_page'         => $count_only ? 1 : $per_page,
            'paged'                  => ! $count_only && $per_page > 0 ? max( 1, absint( $paged ) ) : 1,
            'orderby'                => 'title',
            'order'                  => 'ASC',
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => false,
            'update_post_meta_cache' => ! $count_only,
            'update_post_term_cache' => ! $count_only,
        );

        if ( $count_only ) {
            $args['fields'] = 'ids';
        }

        if ( '' !== $search ) {
            $args['s'] = $search;
        }

        if ( $tax_query ) {
            $args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
        }

        if ( $featured_post && $atts['excludeFeaturedFromGrid'] ) {
            $args['post__not_in'] = array( (int) $featured_post->ID );
        }

        return $args;
    }

    private function get_resource_tax_query( array $atts ) {
        $tax_query = array();

        if ( $atts['selectedCategoryIds'] ) {
            $tax_query[] = array(
                'taxonomy'         => 'category',
                'field'            => 'term_id',
                'terms'            => $atts['selectedCategoryIds'],
                'include_children' => true,
                'operator'         => 'IN',
            );
        }

        if ( $atts['selectedTagIds'] ) {
            $tax_query[] = array(
                'taxonomy' => 'post_tag',
                'field'    => 'term_id',
                'terms'    => $atts['selectedTagIds'],
                'operator' => 'IN',
            );
        }

        if ( count( $tax_query ) > 1 ) {
            $tax_query['relation'] = 'AND';
        }

        return $tax_query;
    }

    private function count_resources( array $atts, $featured_post = null, $search = '' ) {
        $args  = $this->get_resource_query_args( $atts, $featured_post, 1, 1, true, $search );
        $query = new WP_Query( $args );
        $total = (int) $query->found_posts;

        wp_reset_postdata();

        return $total;
    }

    private function get_ajax_attributes( array $atts ) {
        return array(
            'blockUid'                => $atts['blockUid'],
            'postType'                => $atts['postType'],
            'selectedCategoryIds'     => $atts['selectedCategoryIds'],
            'selectedTagIds'          => $atts['selectedTagIds'],
            'resourcesLimit'          => $atts['resourcesLimit'],
            'featuredPostId'          => $atts['featuredPostId'],
            'featuredCategoryId'      => $atts['featuredCategoryId'],
            'excludeFeaturedFromGrid' => $atts['excludeFeaturedFromGrid'],
            'showImage'               => $atts['showImage'],
            'imageSize'               => $atts['imageSize'],
            'showDate'                => $atts['showDate'],
            'showExcerpt'             => $atts['showExcerpt'],
            'excerptLength'           => $atts['excerptLength'],
            'showCategoryBadges'      => $atts['showCategoryBadges'],
            'showTagBadges'           => $atts['showTagBadges'],
            'openNewTab'              => $atts['openNewTab'],
            'noResultsText'           => $atts['noResultsText'],
        );
    }

    private function get_total_text( $total ) {
        $total = absint( $total );

        return sprintf(
            _n( '%s recurso', '%s recursos', $total, 'biblioteca-dge-destacado-grid' ),
            number_format_i18n( $total )
        );
    }

    private function render_resources_inner( array $atts, array $resources, $page_var, $uid ) {
        ob_start();
        ?>
        <?php if ( $resources['posts'] ) : ?>
            <div class="bdge-carousel-shell" data-bdge-carousel>
                <button class="bdge-carousel-button bdge-carousel-button-prev" type="button" data-bdge-carousel-dir="prev" aria-label="<?php echo esc_attr__( 'Mover recursos hacia atrás', 'biblioteca-dge-destacado-grid' ); ?>">‹</button>
                <div class="bdge-carousel-viewport" data-bdge-carousel-viewport tabindex="0" aria-label="<?php echo esc_attr__( 'Carrusel de recursos', 'biblioteca-dge-destacado-grid' ); ?>">
                    <div class="bdge-carousel-track">
                        <?php foreach ( $resources['posts'] as $post ) : ?>
                            <?php echo $this->render_card( $atts, $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button class="bdge-carousel-button bdge-carousel-button-next" type="button" data-bdge-carousel-dir="next" aria-label="<?php echo esc_attr__( 'Mover recursos hacia adelante', 'biblioteca-dge-destacado-grid' ); ?>">›</button>
            </div>
            <?php echo $this->render_pagination( $resources['current_page'], $resources['max_pages'], $page_var, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php else : ?>
            <div class="bdge-no-results"><?php echo esc_html( $atts['noResultsText'] ); ?></div>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    private function get_page_var( $block_uid ) {
        return 'bdg_page_' . sanitize_key( (string) $block_uid );
    }

    private function get_current_page( $page_var ) {
        if ( empty( $page_var ) || ! isset( $_GET[ $page_var ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return 1;
        }

        return max( 1, absint( wp_unslash( $_GET[ $page_var ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    private function render_pagination( $current_page, $max_pages, $page_var, $anchor_id ) {
        $current_page = max( 1, absint( $current_page ) );
        $max_pages    = max( 1, absint( $max_pages ) );

        if ( $max_pages < 2 ) {
            return '';
        }

        $items = $this->get_pagination_items( $current_page, $max_pages );

        ob_start();
        ?>
        <nav class="bdge-pagination" aria-label="<?php echo esc_attr__( 'Paginación de recursos', 'biblioteca-dge-destacado-grid' ); ?>">
            <?php if ( $current_page > 1 ) : ?>
                <a class="bdge-page-link bdge-page-prev" href="<?php echo esc_url( $this->get_pagination_url( $page_var, $current_page - 1, $anchor_id ) ); ?>" data-bdge-page="<?php echo esc_attr( $current_page - 1 ); ?>" aria-label="<?php echo esc_attr__( 'Página anterior', 'biblioteca-dge-destacado-grid' ); ?>">‹</a>
            <?php endif; ?>

            <?php foreach ( $items as $item ) : ?>
                <?php if ( 'ellipsis' === $item ) : ?>
                    <span class="bdge-page-ellipsis" aria-hidden="true">…</span>
                <?php elseif ( (int) $item === $current_page ) : ?>
                    <span class="bdge-page-link is-current" aria-current="page"><?php echo esc_html( number_format_i18n( $item ) ); ?></span>
                <?php else : ?>
                    <a class="bdge-page-link" href="<?php echo esc_url( $this->get_pagination_url( $page_var, (int) $item, $anchor_id ) ); ?>" data-bdge-page="<?php echo esc_attr( (int) $item ); ?>"><?php echo esc_html( number_format_i18n( $item ) ); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ( $current_page < $max_pages ) : ?>
                <a class="bdge-page-link bdge-page-next" href="<?php echo esc_url( $this->get_pagination_url( $page_var, $current_page + 1, $anchor_id ) ); ?>" data-bdge-page="<?php echo esc_attr( $current_page + 1 ); ?>" aria-label="<?php echo esc_attr__( 'Página siguiente', 'biblioteca-dge-destacado-grid' ); ?>">›</a>
            <?php endif; ?>
        </nav>
        <?php
        return ob_get_clean();
    }

    private function get_pagination_items( $current_page, $max_pages ) {
        if ( $max_pages <= 7 ) {
            return range( 1, $max_pages );
        }

        $pages = array( 1, $max_pages, $current_page - 1, $current_page, $current_page + 1 );

        if ( $current_page <= 4 ) {
            $pages = array_merge( $pages, array( 2, 3, 4, 5 ) );
        }

        if ( $current_page >= $max_pages - 3 ) {
            $pages = array_merge( $pages, array( $max_pages - 4, $max_pages - 3, $max_pages - 2, $max_pages - 1 ) );
        }

        $pages = array_values(
            array_unique(
                array_filter(
                    array_map( 'absint', $pages ),
                    static function ( $page ) use ( $max_pages ) {
                        return $page >= 1 && $page <= $max_pages;
                    }
                )
            )
        );

        sort( $pages );

        $items = array();
        $last  = 0;

        foreach ( $pages as $page ) {
            if ( $last && $page > $last + 1 ) {
                $items[] = 'ellipsis';
            }
            $items[] = $page;
            $last    = $page;
        }

        return $items;
    }

    private function get_pagination_url( $page_var, $page, $anchor_id ) {
        $url = $page <= 1 ? remove_query_arg( $page_var ) : add_query_arg( $page_var, absint( $page ) );

        return $url . '#' . rawurlencode( $anchor_id );
    }

    private function render_search( array $atts, $uid ) {
        ob_start();
        ?>
        <form class="bdge-live-search" data-bdge-live-search role="search" aria-label="<?php echo esc_attr__( 'Buscar recursos educativos', 'biblioteca-dge-destacado-grid' ); ?>">
            <label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-search"><?php echo esc_html__( 'Buscar recursos educativos', 'biblioteca-dge-destacado-grid' ); ?></label>
            <input
                id="<?php echo esc_attr( $uid ); ?>-search"
                class="bdge-live-search-input"
                type="search"
                data-bdge-search-input
                placeholder="<?php echo esc_attr( $atts['searchPlaceholder'] ); ?>"
                autocomplete="off"
            >
            <?php if ( '' !== $atts['searchButtonText'] ) : ?>
                <button class="bdge-live-search-button" type="submit"><?php echo esc_html( $atts['searchButtonText'] ); ?></button>
            <?php endif; ?>
            <span class="bdge-live-search-status" data-bdge-search-status aria-live="polite"></span>
        </form>
        <?php
        return ob_get_clean();
    }

    private function render_featured( array $atts, WP_Post $post ) {
        $permalink   = get_permalink( $post );
        $title       = get_the_title( $post );
        $excerpt     = $this->get_trimmed_excerpt( $post, $atts['excerptLength'] );
        $image_url   = get_the_post_thumbnail_url( $post, $atts['featuredImageSize'] );
        $link_target = $atts['openNewTab'] ? ' target="_blank" rel="noopener noreferrer"' : '';

        ob_start();
        ?>
        <section class="bdge-featured" aria-labelledby="bdge-featured-title-<?php echo esc_attr( $post->ID ); ?>">
            <h3 id="bdge-featured-title-<?php echo esc_attr( $post->ID ); ?>" class="bdge-featured-heading"><?php echo esc_html( $atts['featuredLabel'] ); ?></h3>
            <article class="bdge-featured-card">
                <a class="bdge-featured-media" href="<?php echo esc_url( $permalink ); ?>"<?php echo $link_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <?php if ( $image_url ) : ?>
                        <img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy">
                    <?php else : ?>
                        <span class="bdge-image-placeholder" aria-hidden="true"></span>
                    <?php endif; ?>
                </a>
                <div class="bdge-featured-info">
                    <span class="bdge-featured-badge"><?php echo esc_html( $atts['featuredLabel'] ); ?></span>
                    <h4 class="bdge-featured-title"><a href="<?php echo esc_url( $permalink ); ?>"<?php echo $link_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $title ); ?></a></h4>
                    <?php if ( $excerpt ) : ?>
                        <p class="bdge-featured-excerpt"><?php echo esc_html( $excerpt ); ?></p>
                    <?php endif; ?>
                    <?php if ( '' !== $atts['featuredNote'] ) : ?>
                        <p class="bdge-featured-note"><?php echo esc_html( $atts['featuredNote'] ); ?></p>
                    <?php endif; ?>
                    <?php if ( '' !== $atts['featuredButtonText'] ) : ?>
                        <a class="bdge-button bdge-button-primary" href="<?php echo esc_url( $permalink ); ?>"<?php echo $link_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $atts['featuredButtonText'] ); ?></a>
                    <?php endif; ?>
                </div>
            </article>
        </section>
        <?php
        return ob_get_clean();
    }

    private function render_card( array $atts, WP_Post $post ) {
        $permalink   = get_permalink( $post );
        $title       = get_the_title( $post );
        $excerpt     = $this->get_trimmed_excerpt( $post, $atts['excerptLength'] );
        $image_url   = get_the_post_thumbnail_url( $post, $atts['imageSize'] );
        $link_target = $atts['openNewTab'] ? ' target="_blank" rel="noopener noreferrer"' : '';

        ob_start();
        ?>
        <article class="bdge-card">
            <?php if ( $atts['showImage'] ) : ?>
                <a class="bdge-card-media" href="<?php echo esc_url( $permalink ); ?>"<?php echo $link_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <?php if ( $image_url ) : ?>
                        <img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy">
                    <?php else : ?>
                        <span class="bdge-image-placeholder" aria-hidden="true"></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>

            <div class="bdge-card-body">
                <?php if ( $atts['showDate'] ) : ?>
                    <div class="bdge-card-date"><?php echo esc_html( get_the_date( '', $post ) ); ?></div>
                <?php endif; ?>

                <h4 class="bdge-card-title"><a href="<?php echo esc_url( $permalink ); ?>"<?php echo $link_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $title ); ?></a></h4>

                <?php if ( $atts['showExcerpt'] && $excerpt ) : ?>
                    <p class="bdge-card-excerpt"><?php echo esc_html( $excerpt ); ?></p>
                <?php endif; ?>

                <?php echo $this->render_badges( $atts, $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        </article>
        <?php
        return ob_get_clean();
    }

    private function render_badges( array $atts, $post_id ) {
        $badges = array();

        if ( $atts['showCategoryBadges'] ) {
            $badges = array_merge( $badges, $this->get_term_badges( $post_id, 'category', 3 ) );
        }

        if ( $atts['showTagBadges'] ) {
            $badges = array_merge( $badges, $this->get_term_badges( $post_id, 'post_tag', 3 ) );
        }

        if ( ! $badges ) {
            return '';
        }

        ob_start();
        ?>
        <div class="bdge-card-badges">
            <?php foreach ( $badges as $badge ) : ?>
                <span class="bdge-card-badge"><?php echo esc_html( $badge ); ?></span>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private function get_term_badges( $post_id, $taxonomy, $limit ) {
        $terms = get_the_terms( $post_id, $taxonomy );
        if ( empty( $terms ) || is_wp_error( $terms ) ) {
            return array();
        }

        $names = array();
        foreach ( $terms as $term ) {
            $names[] = html_entity_decode( $term->name, ENT_QUOTES, get_bloginfo( 'charset' ) );
            if ( count( $names ) >= $limit ) {
                break;
            }
        }

        return $names;
    }

    private function get_trimmed_excerpt( WP_Post $post, $length ) {
        $text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
        $text = strip_shortcodes( $text );
        $text = wp_strip_all_tags( $text );
        $text = preg_replace( '/\s+/', ' ', $text );
        $text = trim( (string) $text );

        if ( '' === $text ) {
            return '';
        }

        return wp_trim_words( $text, $length, '…' );
    }

    private function get_editor_data() {
        return array(
            'restBase'   => '/' . self::REST_NS,
            'categories' => $this->get_terms_for_editor( 'category', true ),
            'tags'       => $this->get_terms_for_editor( 'post_tag', false ),
        );
    }

    private function get_terms_for_editor( $taxonomy, $hierarchical ) {
        if ( ! taxonomy_exists( $taxonomy ) ) {
            return array();
        }

        $terms = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
            )
        );

        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return array();
        }

        if ( ! $hierarchical ) {
            return array_map(
                static function ( $term ) {
                    return array(
                        'id'     => (int) $term->term_id,
                        'name'   => html_entity_decode( $term->name, ENT_QUOTES, get_bloginfo( 'charset' ) ),
                        'slug'   => $term->slug,
                        'count'  => (int) $term->count,
                        'parent' => (int) $term->parent,
                        'depth'  => 0,
                    );
                },
                $terms
            );
        }

        $by_parent = array();
        foreach ( $terms as $term ) {
            $parent = (int) $term->parent;
            if ( ! isset( $by_parent[ $parent ] ) ) {
                $by_parent[ $parent ] = array();
            }
            $by_parent[ $parent ][] = $term;
        }

        $ordered = array();
        $walk    = function ( $parent, $depth ) use ( &$walk, &$ordered, $by_parent ) {
            if ( empty( $by_parent[ $parent ] ) ) {
                return;
            }

            foreach ( $by_parent[ $parent ] as $term ) {
                $ordered[] = array(
                    'id'     => (int) $term->term_id,
                    'name'   => html_entity_decode( $term->name, ENT_QUOTES, get_bloginfo( 'charset' ) ),
                    'slug'   => $term->slug,
                    'count'  => (int) $term->count,
                    'parent' => (int) $term->parent,
                    'depth'  => (int) $depth,
                );
                $walk( (int) $term->term_id, $depth + 1 );
            }
        };

        $walk( 0, 0 );

        return $ordered;
    }

    private function clean_int_array( $values ) {
        if ( ! is_array( $values ) ) {
            return array();
        }

        $clean = array();
        foreach ( $values as $value ) {
            $value = absint( $value );
            if ( $value ) {
                $clean[] = $value;
            }
        }

        return array_values( array_unique( $clean ) );
    }
}

new Biblioteca_DGE_Destacado_Grid();
