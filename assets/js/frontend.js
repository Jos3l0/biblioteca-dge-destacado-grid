( function () {
    'use strict';

    var config = window.bibliotecaDgeDestacadoGridFront || {};

    function closest( element, selector ) {
        while ( element && element.nodeType === 1 ) {
            if ( element.matches && element.matches( selector ) ) {
                return element;
            }
            element = element.parentElement;
        }
        return null;
    }

    function getAttributes( container ) {
        try {
            return JSON.parse( container.getAttribute( 'data-attributes' ) || '{}' );
        } catch ( error ) {
            return {};
        }
    }

    function getBlock( container ) {
        return closest( container, '.bdge-wrap' );
    }

    function getCurrentSearch( container ) {
        var block = getBlock( container );
        var input = block ? block.querySelector( '[data-bdge-search-input]' ) : null;
        return input ? input.value.trim() : '';
    }

    function setLoading( container, state ) {
        container.classList.toggle( 'is-loading', !! state );
        container.setAttribute( 'aria-busy', state ? 'true' : 'false' );

        var block = getBlock( container );
        if ( block ) {
            block.classList.toggle( 'is-searching', !! state );
        }

        var links = container.querySelectorAll( '.bdge-page-link' );
        links.forEach( function ( link ) {
            if ( link.tagName && link.tagName.toLowerCase() === 'a' ) {
                link.setAttribute( 'aria-disabled', state ? 'true' : 'false' );
            }
        } );
    }

    function updateTotal( container, text ) {
        var section = closest( container, '.bdge-resources-section' );
        if ( ! section ) {
            return;
        }

        var total = section.querySelector( '[data-bdge-total]' );
        if ( total && text ) {
            total.textContent = text;
        }
    }

    function updateSearchStatus( container, data, search ) {
        var block = getBlock( container );
        var status = block ? block.querySelector( '[data-bdge-search-status]' ) : null;

        if ( ! status ) {
            return;
        }

        if ( search ) {
            status.textContent = data && data.totalText ? data.totalText + ' encontrados' : '';
        } else {
            status.textContent = '';
        }
    }

    function buildUrl( attrs, page, search ) {
        var restUrl = config.restUrl || '';
        var separator = restUrl.indexOf( '?' ) === -1 ? '?' : '&';
        var url = restUrl + separator + 'page=' + encodeURIComponent( page ) + '&attrs=' + encodeURIComponent( JSON.stringify( attrs ) );

        if ( search ) {
            url += '&search=' + encodeURIComponent( search );
        }

        return url;
    }

    function loadPage( container, page, fallbackUrl, search ) {
        var attrs = getAttributes( container );
        var requestedSearch = typeof search === 'string' ? search.trim() : getCurrentSearch( container );
        page = parseInt( page, 10 ) || 1;

        if ( ! config.restUrl || ! attrs.blockUid ) {
            if ( fallbackUrl ) {
                window.location.href = fallbackUrl;
            }
            return;
        }

        setLoading( container, true );

        fetch( buildUrl( attrs, page, requestedSearch ), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': config.nonce || ''
            }
        } ).then( function ( response ) {
            if ( ! response.ok ) {
                throw new Error( 'Request failed' );
            }
            return response.json();
        } ).then( function ( data ) {
            if ( ! data || typeof data.html !== 'string' ) {
                throw new Error( 'Invalid response' );
            }

            container.innerHTML = data.html;
            container.setAttribute( 'data-page', data.currentPage || page );
            updateTotal( container, data.totalText );
            updateSearchStatus( container, data, requestedSearch );
            setLoading( container, false );
            initCarousel( container );
        } ).catch( function () {
            setLoading( container, false );
            if ( fallbackUrl ) {
                window.location.href = fallbackUrl;
            }
        } );
    }

    function updateCarouselButtons( shell ) {
        var viewport = shell.querySelector( '[data-bdge-carousel-viewport]' );
        var prev = shell.querySelector( '[data-bdge-carousel-dir="prev"]' );
        var next = shell.querySelector( '[data-bdge-carousel-dir="next"]' );
        var container = closest( shell, '[data-bdge-resources]' );

        if ( ! viewport || ! prev || ! next ) {
            return;
        }

        var maxScroll = Math.max( 0, viewport.scrollWidth - viewport.clientWidth );
        var hasPrevPage = !! ( container && container.querySelector( '.bdge-page-prev[data-bdge-page]' ) );
        var hasNextPage = !! ( container && container.querySelector( '.bdge-page-next[data-bdge-page]' ) );
        var canPrev = viewport.scrollLeft > 4 || hasPrevPage;
        var canNext = viewport.scrollLeft < maxScroll - 4 || hasNextPage;

        prev.disabled = ! canPrev;
        next.disabled = ! canNext;
    }

    function scrollCarousel( button ) {
        var shell = closest( button, '[data-bdge-carousel]' );
        var container = closest( button, '[data-bdge-resources]' );
        var viewport = shell ? shell.querySelector( '[data-bdge-carousel-viewport]' ) : null;
        var direction = button.getAttribute( 'data-bdge-carousel-dir' ) === 'prev' ? -1 : 1;

        if ( ! shell || ! container || ! viewport ) {
            return;
        }

        var maxScroll = Math.max( 0, viewport.scrollWidth - viewport.clientWidth );
        var nearStart = viewport.scrollLeft <= 4;
        var nearEnd = viewport.scrollLeft >= maxScroll - 4;
        var pageLink = null;

        if ( direction > 0 && nearEnd ) {
            pageLink = container.querySelector( '.bdge-page-next[data-bdge-page]' );
        }

        if ( direction < 0 && nearStart ) {
            pageLink = container.querySelector( '.bdge-page-prev[data-bdge-page]' );
        }

        if ( pageLink && ! container.classList.contains( 'is-loading' ) ) {
            loadPage( container, pageLink.getAttribute( 'data-bdge-page' ), pageLink.getAttribute( 'href' ) );
            return;
        }

        viewport.scrollBy( {
            left: direction * Math.max( 160, viewport.clientWidth * 0.85 ),
            behavior: 'smooth'
        } );
    }

    function initCarousel( scope ) {
        var shells = scope.querySelectorAll ? scope.querySelectorAll( '[data-bdge-carousel]' ) : [];

        shells.forEach( function ( shell ) {
            var viewport = shell.querySelector( '[data-bdge-carousel-viewport]' );
            if ( ! viewport || viewport._bdgeCarouselReady ) {
                updateCarouselButtons( shell );
                return;
            }

            var isDown = false;
            var startX = 0;
            var scrollLeft = 0;

            viewport._bdgeCarouselReady = true;

            viewport.addEventListener( 'pointerdown', function ( event ) {
                if ( event.pointerType === 'mouse' && event.button !== 0 ) {
                    return;
                }
                isDown = true;
                startX = event.clientX;
                scrollLeft = viewport.scrollLeft;
                viewport.classList.add( 'is-dragging' );
                viewport.setPointerCapture( event.pointerId );
            } );

            viewport.addEventListener( 'pointermove', function ( event ) {
                if ( ! isDown ) {
                    return;
                }
                event.preventDefault();
                viewport.scrollLeft = scrollLeft - ( event.clientX - startX );
                updateCarouselButtons( shell );
            } );

            [ 'pointerup', 'pointercancel', 'lostpointercapture' ].forEach( function ( eventName ) {
                viewport.addEventListener( eventName, function () {
                    isDown = false;
                    viewport.classList.remove( 'is-dragging' );
                    updateCarouselButtons( shell );
                } );
            } );

            viewport.addEventListener( 'scroll', function () {
                window.requestAnimationFrame( function () {
                    updateCarouselButtons( shell );
                } );
            } );

            updateCarouselButtons( shell );
        } );
    }

    function initLiveSearch( block, container ) {
        var form = block.querySelector( '[data-bdge-live-search]' );
        var input = block.querySelector( '[data-bdge-search-input]' );
        var timer = null;

        if ( ! form || ! input || input._bdgeSearchReady ) {
            return;
        }

        input._bdgeSearchReady = true;

        function runSearch() {
            loadPage( container, 1, null, input.value.trim() );
        }

        input.addEventListener( 'input', function () {
            window.clearTimeout( timer );
            timer = window.setTimeout( runSearch, 280 );
        } );

        input.addEventListener( 'search', function () {
            window.clearTimeout( timer );
            runSearch();
        } );

        form.addEventListener( 'submit', function ( event ) {
            event.preventDefault();
            window.clearTimeout( timer );
            runSearch();
        } );
    }

    function initContainer( container ) {
        var block = getBlock( container );

        container.addEventListener( 'click', function ( event ) {
            var carouselButton = closest( event.target, '[data-bdge-carousel-dir]' );
            var link = closest( event.target, 'a[data-bdge-page]' );

            if ( carouselButton ) {
                event.preventDefault();
                scrollCarousel( carouselButton );
                return;
            }

            if ( ! link ) {
                return;
            }

            event.preventDefault();

            if ( container.classList.contains( 'is-loading' ) ) {
                return;
            }

            loadPage( container, link.getAttribute( 'data-bdge-page' ), link.getAttribute( 'href' ) );
        } );

        if ( block ) {
            initLiveSearch( block, container );
        }

        initCarousel( container );
    }

    function init() {
        var containers = document.querySelectorAll( '[data-bdge-resources]' );
        containers.forEach( initContainer );
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', init );
    } else {
        init();
    }
}() );
