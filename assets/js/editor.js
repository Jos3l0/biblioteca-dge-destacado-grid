( function () {
    var el = wp.element.createElement;
    var useEffect = wp.element.useEffect;
    var useState = wp.element.useState;
    var registerBlockType = wp.blocks.registerBlockType;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = wp.components.PanelBody;
    var TextControl = wp.components.TextControl;
    var ToggleControl = wp.components.ToggleControl;
    var RangeControl = wp.components.RangeControl;
    var SelectControl = wp.components.SelectControl;
    var CheckboxControl = wp.components.CheckboxControl;
    var Button = wp.components.Button;
    var Spinner = wp.components.Spinner;
    var Notice = wp.components.Notice;
    var ServerSideRender = wp.serverSideRender;
    var useSelect = wp.data.useSelect;
    var apiFetch = wp.apiFetch;
    var __ = wp.i18n.__;

    var settings = window.bibliotecaDgeDestacadoGrid || { restBase: '/biblioteca-dge-destacado/v1', categories: [], tags: [] };

    function toggleId( values, id, checked ) {
        values = Array.isArray( values ) ? values.slice() : [];
        id = parseInt( id, 10 );

        if ( checked && values.indexOf( id ) === -1 ) {
            values.push( id );
        }

        if ( ! checked ) {
            values = values.filter( function ( value ) {
                return parseInt( value, 10 ) !== id;
            } );
        }

        return values;
    }

    function termOptions( terms, placeholder ) {
        var options = [ { label: placeholder, value: 0 } ];
        terms.forEach( function ( term ) {
            var prefix = '';
            for ( var i = 0; i < ( term.depth || 0 ); i++ ) {
                prefix += '— ';
            }
            options.push( {
                label: prefix + term.name + ' (' + term.count + ')',
                value: term.id
            } );
        } );
        return options;
    }

    function TermCheckboxList( props ) {
        var selected = Array.isArray( props.selected ) ? props.selected : [];
        var terms = props.terms || [];

        if ( ! terms.length ) {
            return el( Notice, { status: 'warning', isDismissible: false }, props.emptyText );
        }

        return el(
            'div',
            { className: 'bdge-editor-term-list' },
            terms.map( function ( term ) {
                var checked = selected.indexOf( term.id ) !== -1;
                var prefix = '';
                for ( var i = 0; i < ( term.depth || 0 ); i++ ) {
                    prefix += '— ';
                }
                return el( CheckboxControl, {
                    key: term.id,
                    label: prefix + term.name + ' (' + term.count + ')',
                    checked: checked,
                    onChange: function ( value ) {
                        props.onChange( toggleId( selected, term.id, value ) );
                    }
                } );
            } )
        );
    }

    function FeaturedPicker( props ) {
        var attrs = props.attributes;
        var setAttributes = props.setAttributes;
        var categories = settings.categories || [];
        var selectedCategory = parseInt( attrs.featuredCategoryId || 0, 10 );
        var selectedPostId = parseInt( attrs.featuredPostId || 0, 10 );
        var initialSearch = '';
        var states = useState( initialSearch );
        var search = states[0];
        var setSearch = states[1];
        var resultStates = useState( [] );
        var results = resultStates[0];
        var setResults = resultStates[1];
        var loadingStates = useState( false );
        var loading = loadingStates[0];
        var setLoading = loadingStates[1];
        var selectedTitleStates = useState( '' );
        var selectedTitle = selectedTitleStates[0];
        var setSelectedTitle = selectedTitleStates[1];

        useEffect( function () {
            var active = true;

            if ( ! selectedPostId ) {
                setSelectedTitle( '' );
                return function () {
                    active = false;
                };
            }

            apiFetch( {
                path: settings.restBase + '/post-picker?post_type=' + encodeURIComponent( attrs.postType || 'post' ) + '&include=' + selectedPostId + '&per_page=1'
            } ).then( function ( response ) {
                if ( ! active ) return;
                if ( response.items && response.items.length ) {
                    setSelectedTitle( response.items[0].title );
                } else {
                    setSelectedTitle( '' );
                }
            } ).catch( function () {
                if ( active ) {
                    setSelectedTitle( '' );
                }
            } );

            return function () {
                active = false;
            };
        }, [ selectedPostId, attrs.postType ] );

        useEffect( function () {
            var active = true;
            var query = search || '';

            if ( ! selectedCategory && query.length < 2 ) {
                setResults( [] );
                return function () {
                    active = false;
                };
            }

            setLoading( true );
            var timer = window.setTimeout( function () {
                var path = settings.restBase + '/post-picker?post_type=' + encodeURIComponent( attrs.postType || 'post' ) + '&category=' + encodeURIComponent( selectedCategory || 0 ) + '&search=' + encodeURIComponent( query ) + '&per_page=30';
                apiFetch( { path: path } ).then( function ( response ) {
                    if ( ! active ) return;
                    setResults( response.items || [] );
                    setLoading( false );
                } ).catch( function () {
                    if ( ! active ) return;
                    setResults( [] );
                    setLoading( false );
                } );
            }, 300 );

            return function () {
                active = false;
                window.clearTimeout( timer );
            };
        }, [ selectedCategory, search, attrs.postType ] );

        return el(
            'div',
            { className: 'bdge-featured-picker' },
            el( TextControl, {
                label: __( 'ID directo de entrada destacada', 'biblioteca-dge-destacado-grid' ),
                help: __( 'Tiene prioridad sobre la categoría. Usar 0 para limpiar.', 'biblioteca-dge-destacado-grid' ),
                type: 'number',
                value: selectedPostId || '',
                onChange: function ( value ) {
                    setAttributes( { featuredPostId: parseInt( value || 0, 10 ) || 0 } );
                }
            } ),
            selectedPostId ? el( Notice, { status: selectedTitle ? 'success' : 'warning', isDismissible: false }, selectedTitle ? __( 'Seleccionado: ', 'biblioteca-dge-destacado-grid' ) + selectedTitle : __( 'No se pudo encontrar una entrada publicada con ese ID.', 'biblioteca-dge-destacado-grid' ) ) : null,
            el( SelectControl, {
                label: __( 'Categoría para listar entradas destacables', 'biblioteca-dge-destacado-grid' ),
                value: selectedCategory,
                options: termOptions( categories, __( 'Seleccionar categoría', 'biblioteca-dge-destacado-grid' ) ),
                onChange: function ( value ) {
                    setAttributes( { featuredCategoryId: parseInt( value || 0, 10 ) || 0 } );
                }
            } ),
            el( TextControl, {
                label: __( 'Buscar entrada destacada', 'biblioteca-dge-destacado-grid' ),
                help: __( 'Con categoría seleccionada muestra resultados alfabéticos. Sin categoría, escribí al menos 2 caracteres.', 'biblioteca-dge-destacado-grid' ),
                value: search,
                onChange: setSearch
            } ),
            loading ? el( Spinner, null ) : null,
            results.length ? el(
                'div',
                { className: 'bdge-editor-post-results' },
                results.map( function ( item ) {
                    return el(
                        Button,
                        {
                            key: item.id,
                            className: selectedPostId === item.id ? 'is-selected bdge-editor-post-result' : 'bdge-editor-post-result',
                            variant: selectedPostId === item.id ? 'primary' : 'secondary',
                            onClick: function () {
                                setAttributes( { featuredPostId: item.id } );
                                setSelectedTitle( item.title );
                            }
                        },
                        el( 'span', { className: 'bdge-editor-post-result-title' }, item.title ),
                        el( 'span', { className: 'bdge-editor-post-result-id' }, 'ID ' + item.id )
                    );
                } )
            ) : null
        );
    }

    registerBlockType( 'biblioteca-dge/destacado-grid', {
        title: __( 'Biblioteca DGE: destacado y grid', 'biblioteca-dge-destacado-grid' ),
        description: __( 'Muestra un libro destacado del mes y una grilla alfabética filtrada por categorías y etiquetas desde la configuración del bloque.', 'biblioteca-dge-destacado-grid' ),
        icon: 'book-alt',
        category: 'widgets',
        attributes: {
            blockUid: { type: 'string', default: '' },
            headingText: { type: 'string', default: 'Biblioteca Digital' },
            introText: { type: 'string', default: 'Libros y recursos para explorar nuevas historias, fortalecer la alfabetización y la cultura en cada etapa de la vida.' },
            showSearch: { type: 'boolean', default: true },
            searchPlaceholder: { type: 'string', default: 'Buscar recursos educativos...' },
            searchButtonText: { type: 'string', default: 'Buscar' },
            postType: { type: 'string', default: 'post' },
            selectedCategoryIds: { type: 'array', default: [] },
            selectedTagIds: { type: 'array', default: [] },
            resourcesHeadingText: { type: 'string', default: 'Recursos disponibles' },
            resourcesLimit: { type: 'number', default: 0 },
            columns: { type: 'number', default: 4 },
            columnsTablet: { type: 'number', default: 2 },
            columnsMobile: { type: 'number', default: 1 },
            gap: { type: 'number', default: 22 },
            showFeatured: { type: 'boolean', default: true },
            featuredLabel: { type: 'string', default: 'Libro destacado del mes' },
            featuredPostId: { type: 'number', default: 0 },
            featuredCategoryId: { type: 'number', default: 0 },
            featuredNote: { type: 'string', default: 'Selección del equipo DGE por su valor pedagógico y su contribución a la alfabetización.' },
            featuredButtonText: { type: 'string', default: 'Leer online' },
            excludeFeaturedFromGrid: { type: 'boolean', default: true },
            showImage: { type: 'boolean', default: true },
            imageSize: { type: 'string', default: 'medium_large' },
            featuredImageSize: { type: 'string', default: 'medium_large' },
            showDate: { type: 'boolean', default: true },
            showExcerpt: { type: 'boolean', default: true },
            excerptLength: { type: 'number', default: 24 },
            showCategoryBadges: { type: 'boolean', default: true },
            showTagBadges: { type: 'boolean', default: false },
            openNewTab: { type: 'boolean', default: false },
            noResultsText: { type: 'string', default: 'No se encontraron recursos con la configuración seleccionada.' }
        },
        edit: function ( props ) {
            var attrs = props.attributes;
            var setAttributes = props.setAttributes;
            var categories = settings.categories || [];
            var tags = settings.tags || [];

            useEffect( function () {
                if ( ! attrs.blockUid ) {
                    setAttributes( {
                        blockUid: Date.now().toString( 36 ) + '-' + Math.random().toString( 36 ).substring( 2, 10 )
                    } );
                }
            }, [] );

            var postTypes = useSelect( function ( select ) {
                var pts = select( 'core' ).getPostTypes( { per_page: -1 } );
                if ( ! pts ) return null;
                return pts
                    .filter( function ( pt ) { return pt.viewable; } )
                    .map( function ( pt ) { return { label: pt.labels.singular_name + ' (' + pt.slug + ')', value: pt.slug }; } );
            }, [] );

            return el(
                'div',
                { className: 'bdge-editor-wrapper' },
                el(
                    InspectorControls,
                    null,
                    el(
                        PanelBody,
                        { title: __( 'Contenido', 'biblioteca-dge-destacado-grid' ), initialOpen: true },
                        el( TextControl, {
                            label: __( 'Título superior', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.headingText,
                            onChange: function ( value ) { setAttributes( { headingText: value } ); }
                        } ),
                        el( TextControl, {
                            label: __( 'Texto introductorio', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.introText,
                            onChange: function ( value ) { setAttributes( { introText: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Mostrar buscador AJAX superior', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showSearch,
                            onChange: function ( value ) { setAttributes( { showSearch: value } ); }
                        } ),
                        attrs.showSearch ? el( TextControl, {
                            label: __( 'Placeholder del buscador', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.searchPlaceholder,
                            onChange: function ( value ) { setAttributes( { searchPlaceholder: value } ); }
                        } ) : null,
                        attrs.showSearch ? el( TextControl, {
                            label: __( 'Texto del botón del buscador', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.searchButtonText,
                            onChange: function ( value ) { setAttributes( { searchButtonText: value } ); }
                        } ) : null,
                        ! postTypes ? el( Spinner, null ) : el( SelectControl, {
                            label: __( 'Post type', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.postType,
                            options: postTypes,
                            onChange: function ( value ) { setAttributes( { postType: value } ); }
                        } )
                    ),
                    el(
                        PanelBody,
                        { title: __( 'Libro destacado del mes', 'biblioteca-dge-destacado-grid' ), initialOpen: true },
                        el( ToggleControl, {
                            label: __( 'Mostrar destacado', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showFeatured,
                            onChange: function ( value ) { setAttributes( { showFeatured: value } ); }
                        } ),
                        el( TextControl, {
                            label: __( 'Título del destacado', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.featuredLabel,
                            onChange: function ( value ) { setAttributes( { featuredLabel: value } ); }
                        } ),
                        el( FeaturedPicker, { attributes: attrs, setAttributes: setAttributes } ),
                        el( TextControl, {
                            label: __( 'Nota pedagógica', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.featuredNote,
                            onChange: function ( value ) { setAttributes( { featuredNote: value } ); }
                        } ),
                        el( TextControl, {
                            label: __( 'Texto del botón', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.featuredButtonText,
                            onChange: function ( value ) { setAttributes( { featuredButtonText: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Excluir destacado de la grilla', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.excludeFeaturedFromGrid,
                            onChange: function ( value ) { setAttributes( { excludeFeaturedFromGrid: value } ); }
                        } )
                    ),
                    el(
                        PanelBody,
                        { title: __( 'Categorías de la grilla', 'biblioteca-dge-destacado-grid' ), initialOpen: false },
                        el( Notice, { status: 'info', isDismissible: false }, __( 'Las entradas se mostrarán en orden alfabético. Si seleccionás varias categorías, se incluirán entradas que pertenezcan a cualquiera de ellas.', 'biblioteca-dge-destacado-grid' ) ),
                        el( TermCheckboxList, {
                            terms: categories,
                            selected: attrs.selectedCategoryIds,
                            emptyText: __( 'No hay categorías disponibles.', 'biblioteca-dge-destacado-grid' ),
                            onChange: function ( values ) { setAttributes( { selectedCategoryIds: values } ); }
                        } )
                    ),
                    el(
                        PanelBody,
                        { title: __( 'Etiquetas de la grilla', 'biblioteca-dge-destacado-grid' ), initialOpen: false },
                        el( Notice, { status: 'info', isDismissible: false }, __( 'El conteo y el carrusel respetan exactamente las etiquetas seleccionadas. Si también hay categorías, se muestran entradas que coincidan con ambos criterios.', 'biblioteca-dge-destacado-grid' ) ),
                        el( TermCheckboxList, {
                            terms: tags,
                            selected: attrs.selectedTagIds,
                            emptyText: __( 'No hay etiquetas disponibles.', 'biblioteca-dge-destacado-grid' ),
                            onChange: function ( values ) { setAttributes( { selectedTagIds: values } ); }
                        } )
                    ),
                    el(
                        PanelBody,
                        { title: __( 'Grilla y visualización', 'biblioteca-dge-destacado-grid' ), initialOpen: false },
                        el( TextControl, {
                            label: __( 'Título de la grilla', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.resourcesHeadingText,
                            onChange: function ( value ) { setAttributes( { resourcesHeadingText: value } ); }
                        } ),
                        el( RangeControl, {
                            label: __( 'Recursos por página (0 = todos sin paginado)', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.resourcesLimit,
                            min: 0,
                            max: 1000,
                            onChange: function ( value ) { setAttributes( { resourcesLimit: value } ); }
                        } ),
                        el( RangeControl, {
                            label: __( 'Columnas escritorio', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.columns,
                            min: 1,
                            max: 6,
                            onChange: function ( value ) { setAttributes( { columns: value } ); }
                        } ),
                        el( RangeControl, {
                            label: __( 'Columnas tablet', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.columnsTablet,
                            min: 1,
                            max: 4,
                            onChange: function ( value ) { setAttributes( { columnsTablet: value } ); }
                        } ),
                        el( RangeControl, {
                            label: __( 'Columnas móvil', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.columnsMobile,
                            min: 1,
                            max: 2,
                            onChange: function ( value ) { setAttributes( { columnsMobile: value } ); }
                        } ),
                        el( RangeControl, {
                            label: __( 'Separación', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.gap,
                            min: 0,
                            max: 60,
                            onChange: function ( value ) { setAttributes( { gap: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Mostrar imagen', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showImage,
                            onChange: function ( value ) { setAttributes( { showImage: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Mostrar fecha', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showDate,
                            onChange: function ( value ) { setAttributes( { showDate: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Mostrar extracto', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showExcerpt,
                            onChange: function ( value ) { setAttributes( { showExcerpt: value } ); }
                        } ),
                        attrs.showExcerpt ? el( RangeControl, {
                            label: __( 'Largo del extracto', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.excerptLength,
                            min: 5,
                            max: 80,
                            onChange: function ( value ) { setAttributes( { excerptLength: value } ); }
                        } ) : null,
                        el( ToggleControl, {
                            label: __( 'Mostrar badges de categorías', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showCategoryBadges,
                            onChange: function ( value ) { setAttributes( { showCategoryBadges: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Mostrar badges de etiquetas', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.showTagBadges,
                            onChange: function ( value ) { setAttributes( { showTagBadges: value } ); }
                        } ),
                        el( ToggleControl, {
                            label: __( 'Abrir enlaces en nueva pestaña', 'biblioteca-dge-destacado-grid' ),
                            checked: attrs.openNewTab,
                            onChange: function ( value ) { setAttributes( { openNewTab: value } ); }
                        } ),
                        el( TextControl, {
                            label: __( 'Texto sin resultados', 'biblioteca-dge-destacado-grid' ),
                            value: attrs.noResultsText,
                            onChange: function ( value ) { setAttributes( { noResultsText: value } ); }
                        } )
                    )
                ),
                el( ServerSideRender, {
                    block: 'biblioteca-dge/destacado-grid',
                    attributes: attrs
                } )
            );
        },
        save: function () {
            return null;
        }
    } );
}() );
