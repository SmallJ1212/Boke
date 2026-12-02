const nav = document.querySelector('nav');
if (!nav.classList.contains('sakura_nav')) {
    init_iro_nav();
}
function init_iro_nav() {
// å¯¼èªæ é¿åº¦éå¶
    function initNavWidth() {
        const nav = document.querySelector('nav');
        const checkWidth = () => {
            if (nav.offsetWidth > 1200) {
                nav.style.overflowX = 'hidden';
                nav.style.maxWidth = '1200px';
            } else {
                nav.style.overflowX = '';
                nav.style.maxWidth = '';
            }
        };
        checkWidth();
        window.addEventListener('resize', checkWidth);
    }

    document.addEventListener('DOMContentLoaded', initNavWidth);
    document.addEventListener('pjax:complete', initNavWidth);

// å®ä¹DOMåç´ 
const DOM = {
    bgNext: document.getElementById("bg-next"),
    navSearchWrapper: document.querySelector(".nav-search-wrapper"),
    searchbox: document.querySelector(".searchbox.js-toggle-search"),
    divider: document.querySelector(".nav-search-divider"),
};

if (!DOM.bgNext) {
    DOM.bgNext = document.createElement('div'); // ç»ä¸ä¸ªèæçåç´ ï¼åé¢ä¸åä¸ä¸ªä¸ªå¤æ­åç´ æ¯å¦å­å¨
}

// å®ä¹å¨ç»åæ°
const ANIMATION = {
    easing: "cubic-bezier(0.34, 1.56, 0.64, 1)",
    duration: "0.6s",
    durationMs: 600,
};

// æ¹è¿çç¶æç®¡çå¨
const StateManager = {
    init() {
        try {
            const currentIsHome = location.pathname === "/" || location.pathname === "/index.php";
        
            // å¼ºå¶éç½®éä¸»é¡µç¶æ
            if(!currentIsHome && sessionStorage.getItem("bgNextState")){
                sessionStorage.removeItem("bgNextState");
            }

            if (sessionStorage.getItem("bgNextState")) {
                return this.getState();
            }
            const state = {
                lastPageWasHome: false,
                isTransitioning: false,
                firstLoad: true,
                initialized: false,
                firstHomeTransition: true, // æ°å¢ï¼è¿½è¸ªç¬¬ä¸æ¬¡ä¸»é¡µè¿æ¸¡
                initializedOutsideHome: false // æ°å¢ï¼è¿½è¸ªæ¯å¦å¨éä¸»é¡µå®æåå§å
            };
            this.setState(state);
            return state;
        } catch (e) {
            console.warn('StateManager initialization failed:', e);
            return {
                lastPageWasHome: false,
                isTransitioning: false,
                firstLoad: true,
                initialized: false,
                firstHomeTransition: true,
                initializedOutsideHome: false
            };
        }
    },

    getState() {
        return JSON.parse(sessionStorage.getItem("bgNextState"));
    },

    setState(state) {
        sessionStorage.setItem("bgNextState", JSON.stringify(state));
    },

    update(changes) {
        this.setState({
            ...this.getState(),
            ...changes,
        });
    },
    
    clear() {
        sessionStorage.removeItem("bgNextState");
    },
};

// è®¾ç½®å¨ç»è¿æ¸¡
const setTransitions = () => {
    DOM.bgNext.style.transition = `all ${ANIMATION.duration} ${ANIMATION.easing}`;
    DOM.navSearchWrapper.style.transition = `all ${ANIMATION.duration} ${ANIMATION.easing}`;

    if (DOM.searchbox) {
        DOM.searchbox.style.transition = `transform ${ANIMATION.duration} ${ANIMATION.easing}`;
    }

    if (DOM.divider) {
        DOM.divider.style.transition = !DOM.searchbox
            ? `all ${ANIMATION.duration} ${ANIMATION.easing}`
            : `transform ${ANIMATION.duration} ${ANIMATION.easing}`;
    }
};

// åå§ååç´ ç¶æ - ä¼ååççæ¬
const initElementStates = (isEntering, bgNextWidth, initialWidth, isFirstLoad = false) => {
    // ç¡®ä¿åç´ å¯è§æ§åä½ç½®éç½®
    const resetElement = (element, styles) => {
        if (element) {
            element.style.cssText = styles;
            // å¼ºå¶éç»
            void element.offsetWidth;
        }
    };

    // éç½®ææåç´ çè¿æ¸¡
    [DOM.bgNext, DOM.navSearchWrapper, DOM.searchbox, DOM.divider].forEach(el => {
        if (el) el.style.transition = 'none';
    });

    // åå§åå¯¼èªå®¹å¨å®½åº¦ - ç§»é¤overflowè®¾ç½®
    resetElement(DOM.navSearchWrapper, `
        width: ${initialWidth}px;
    `);
    // åå§å bg-next åç´ 
    resetElement(DOM.bgNext, `
        display: block;
        opacity: ${isEntering ? "0" : "1"};
        transform: translateX(${isEntering ? "20px" : "0"});
        pointer-events: auto;
        position: relative;
        z-index: 1;
        transition: none;
    `);

    if (!DOM.searchbox && DOM.divider) {
        if (isEntering && !isFirstLoad) {
            resetElement(DOM.divider, `
                display: block;
                opacity: 0;
                transform: translateX(${isEntering ? "20px" : "0"});
                transition: none;
            `);
        }
    }

    if (isEntering && !isFirstLoad) {
        setInitialPositions(bgNextWidth);
    }

    // å¼ºå¶éç»ææåç´ 
    requestAnimationFrame(() => {
        [DOM.bgNext, DOM.navSearchWrapper, DOM.searchbox, DOM.divider].forEach(el => {
            if (el) void el.offsetWidth;
        });
    });
};

// è®¾ç½®åå§ä½ç½®
const setInitialPositions = (bgNextWidth) => {
    if (DOM.searchbox) {
        DOM.searchbox.style.cssText = `
            transform: translateX(${bgNextWidth}px);
            transition: none;
        `;
    }
    if (DOM.divider) {
        if (!DOM.searchbox) {
            DOM.divider.style.cssText = `
                display: block;
                opacity: 0;
                transform: translateX(${bgNextWidth}px);
                transition: none;
            `;
        } else {
            DOM.divider.style.cssText = `
                transform: translateX(${bgNextWidth}px);
                transition: none;
            `;
        }
    }
};

// ä¼åçå¨ç»æ§è¡å½æ°
const animateElements = (isEntering, bgNextWidth, initialWidth) => {
    // ä½¿ç¨ transform ä»£æ¿ width å¨ç»ä»¥æé«æ§è½
    const animate = () => {
        setTransitions();
        
        // ä¼åå¨ç»æ§è½
        DOM.navSearchWrapper.style.willChange = 'transform, width';
        DOM.bgNext.style.willChange = 'transform, opacity';
        DOM.bgNext.style.pointerEvents = 'auto';
        DOM.bgNext.style.zIndex = '1';

        if (DOM.searchbox) DOM.searchbox.style.willChange = 'transform';
        if (DOM.divider) DOM.divider.style.willChange = 'transform, opacity';

        // ç¡®ä¿å¨å¨ç»å¼å§åoverflowä¸ºhidden
        if (!window._searchWrapperState || !window._searchWrapperState.state) {
            DOM.navSearchWrapper.style.overflow = "hidden";
        }

        const elements = [
            [DOM.bgNext, {
                opacity: isEntering ? "1" : "0",
                transform: `translateX(${isEntering ? "0" : "20px"})`,
                width: `${DOM.bgNext.offsetWidth}px`,
                height: `${DOM.bgNext.offsetWidth}px`,
            }],
            [DOM.navSearchWrapper, {
                width: `${initialWidth + (isEntering ? bgNextWidth : -bgNextWidth)}px`
            }]
        ];

        if (!isEntering) {
            if (DOM.searchbox) {
                elements.push([DOM.searchbox, {
                    transform: `translateX(${bgNextWidth}px)` // ç´æ¥ä½¿ç¨bgNextWidth
                }]);
            }
            if (DOM.divider) {
                elements.push([DOM.divider, {
                    opacity: DOM.searchbox ? "1" : "0",
                    transform: `translateX(${bgNextWidth}px)` // ç´æ¥ä½¿ç¨bgNextWidth
                }]);
            }
        } else {
            if (DOM.searchbox) {
                elements.push([DOM.searchbox, {
                    transform: "translateX(0)"
                }]);
            }
            if (DOM.divider) {
                elements.push([DOM.divider, {
                    opacity: "1",
                    transform: "translateX(0)"
                }]);
            }
        }

        // ç§»é¤ä¹åçtransitionendäºä»¶ï¼æ¹ä¸ºä»å¨å¨ç»å®æåå¤ç
        setTimeout(() => {
            DOM.navSearchWrapper.style.willChange = '';
            DOM.bgNext.style.willChange = '';
            DOM.bgNext.style.pointerEvents = 'auto'; // ç¡®ä¿å¨ç»ç»æåä»å¯ç¹å»
            if (DOM.searchbox) DOM.searchbox.style.willChange = '';
            if (DOM.divider) DOM.divider.style.willChange = '';
            
            // ä»å¨éæç« æ é¢åæ¢ç¶ææ¶éç½®overflow
            if (!window._searchWrapperState || !window._searchWrapperState.state) {
                requestAnimationFrame(() => {
                    DOM.navSearchWrapper.style.overflow = "unset";
                });
            }
        }, ANIMATION.durationMs);

        elements.forEach(([element, styles]) => {
            if (element) {
                Object.assign(element.style, styles);
            }
        });
    };

    // ä½¿ç¨ RAF ç¡®ä¿å¨ç»æµç
    requestAnimationFrame(animate);
};

// é¡µé¢è¿æ¸¡å¤ç
const handlePageTransition = (isHomePage, state) => {
    // æ·»å æ¸çé»è¾
    const cleanupAnimations = () => {
        if (window._searchWrapperState) {
            window._searchWrapperState.state = false;
            if (window._searchWrapperState.hideTimeout) {
                clearTimeout(window._searchWrapperState.hideTimeout);
            }
            if (window._searchWrapperState.scrollRAF) {
                cancelAnimationFrame(window._searchWrapperState.scrollRAF);
            }
        }
        
        // éç½®å¯¼èªæ ·å¼
        DOM.navSearchWrapper.style.overflow = "unset";
        DOM.navSearchWrapper.style.width = "auto";
        delete DOM.navSearchWrapper.dataset.scrollswap;
        DOM.navSearchWrapper.style.setProperty("--dw", "0");

        if (isHomePage) {
            // ç¡®ä¿å¨ä¸»é¡µæ¶ bg-next å¯ç¹å»
            DOM.bgNext.style.pointerEvents = 'auto';
            DOM.bgNext.style.zIndex = '1';
        }
    };

    if (isHomePage === state.lastPageWasHome) {
        cleanupAnimations();
        DOM.bgNext.style.display = isHomePage ? "block" : "none";
        DOM.bgNext.style.transform = isHomePage ? "none" : "translateX(20px)";
        DOM.bgNext.style.opacity = isHomePage ? "1" : "0";
        return;
    }

    // ä½¿ç¨ Performance API ä¼åå¨ç»æ¶æº
    if (window.performance && window.performance.now) {
        const startTime = performance.now();
        
        // æ·»å é²æï¼é¿åå¿«éåæ¢å¯¼è´çå¨ç»é®é¢
        if (state.transitionTimer) {
            cancelAnimationFrame(state.transitionTimer);
        }

        state.transitionTimer = requestAnimationFrame(async () => {
            // ç¡®ä¿å¨éä¸»é¡µåå§ååé¦æ¬¡è¿å¥ä¸»é¡µæ¶éæ°åå§å
            if (isHomePage && state.initializedOutsideHome && !InitController.initialized) {
                await InitController.init();
            }
            
            if (!InitController.initialized) {
                await InitController.init();
            }
            
            const getMeasuredWidth = (element) => {
                return new Promise(resolve => {
                    const clone = element.cloneNode(true);
                    clone.style.cssText = `
                        all: initial !important;
                        position: fixed !important;
                        visibility: hidden !important;
                        display: block !important;
                        max-width: none !important;
                        width: auto !important;
                        height: auto !important;
                        margin: 0 !important;
                        padding: ${getComputedStyle(element).padding} !important;
                        font: ${getComputedStyle(element).font} !important;
                    `;
                    
                    requestAnimationFrame(() => {
                        document.body.appendChild(clone);
                        requestAnimationFrame(() => {
                            const width = clone.getBoundingClientRect().width;
                            document.body.removeChild(clone);
                            resolve(Math.ceil(width));
                        });
                    });
                });
            };

            try {
                const isWebKit = BrowserDetect.isWebKit();
                const originalDisplay = DOM.bgNext.style.display;
                
                // ä¸´æ¶éèææå¯è½å½±åå®½åº¦çåç´ 
                DOM.bgNext.style.display = 'none';
                if (DOM.searchbox) DOM.searchbox.style.visibility = 'hidden';
                if (DOM.divider) DOM.divider.style.visibility = 'hidden';
                
                let wrapperWidth = Math.ceil(DOM.navSearchWrapper.getBoundingClientRect().width);
                
                // æ¢å¤åç´ æ¾ç¤º
                DOM.bgNext.style.display = originalDisplay;
                if (DOM.searchbox) DOM.searchbox.style.visibility = '';
                if (DOM.divider) DOM.divider.style.visibility = '';
                
                const bgWidth = await WidthCalculator.measure(DOM.bgNext, {
                    useCache: true,
                    additionalStyles: 'margin: 0 !important; padding: inherit !important;'
                });
                
                const gap = parseFloat(getComputedStyle(DOM.navSearchWrapper).gap) || 0;
                const finalBgWidth = Math.ceil(bgWidth + gap);
                
                // åªå¨éä¸»é¡µçWebKitç¯å¢ä¸è¡¥åå®½åº¦
                if (isWebKit && !isHomePage) {
                    wrapperWidth = Math.ceil(wrapperWidth + finalBgWidth);
                }
                
                animateTransition(isHomePage, state, finalBgWidth, wrapperWidth);
            } catch (error) {
                console.error('è¿æ¸¡å¤±è´¥:', error);
                cleanupAnimations();
            }
        });
    }
};

// æ§è¡è¿æ¸¡å¨ç»
const animateTransition = (isEntering, state, bgNextWidth, initialWidth) => {

    // å¢å å®¹éæ£æµ
    const currentWidth = DOM.navSearchWrapper.offsetWidth;
    if(Math.abs(initialWidth - currentWidth) > 50){
        console.warn('Width deviation detected, recalculating...');
        initialWidth = currentWidth;
    }

    if (state.isTransitioning) return;

    StateManager.update({
        isTransitioning: true,
    });

    // ä½¿ç¨å­å¨çæµéå®½åº¦è¿è¡éªè¯åä¿®æ­£
    if (state.measuredWidths) {
        const currentInitialWidth = Math.ceil(DOM.navSearchWrapper.getBoundingClientRect().width);
        // ä¿®å¤ï¼å¦ææ¯ç¬¬ä¸æ¬¡æ§è¡éåºå¨ç»ä¸å½åæ¯ä¸»é¡µï¼åå§å®½åº¦éè¦åå»ä¸ä¸ª bgNextWidth
        if (!state.firstExitDone && !isEntering && location.pathname === "/") {
            initialWidth -= bgNextWidth;
            state.firstExitDone = true;
            StateManager.setState(state);
        }
        // æ£æ¥å®½åº¦å·®å¼
        if (Math.abs(currentInitialWidth - state.measuredWidths.initial) > 5) {
            console.debug('Width mismatch detected, recalculating...');
            initialWidth = currentInitialWidth;
        }
    }

    initElementStates(isEntering, bgNextWidth, initialWidth);

    [DOM.bgNext, DOM.navSearchWrapper, DOM.searchbox, DOM.divider].forEach((el) => {
        if (el) void el.offsetWidth;
    });

    requestAnimationFrame(() => {
        setTransitions();
        animateElements(isEntering, bgNextWidth, initialWidth);

        // ä¿®æ¹å¨ç»å®æåçå¤ç
        setTimeout(() => {
            if (!isEntering) {
                DOM.bgNext.style.display = "none";
                DOM.navSearchWrapper.style.width = "auto";
                // ç¡®ä¿å¨non-homeé¡µé¢æ¶æ­£ç¡®è®¾ç½®overflow
                if (!window._searchWrapperState || !window._searchWrapperState.state) {
                    DOM.navSearchWrapper.style.overflow = "unset";
                }
                if (!DOM.searchbox && DOM.divider) {
                    DOM.divider.style.display = "none";
                }
                [DOM.searchbox, DOM.divider].forEach((el) => {
                    if (el) {
                        el.style.transition = "none";
                        el.style.transform = "";
                    }
                });
            }
            StateManager.update({
                isTransitioning: false,
            });
        }, ANIMATION.durationMs);
    });
};

// æ¾ç¤ºæéèbgNextåç´  - ä¼ååççæ¬
const showBgNext = async () => {
    const isHomePage =
        location.pathname === "/" || location.pathname === "/index.php";
    const state = StateManager.getState();

    if (!state.initialized) {
        const widths = await InitController.init();
        state.initialized = true;
        state.measuredWidths = widths;
        StateManager.setState(state);
    }

    if (state.isTransitioning) {
        // å³ä½¿å¨è¿æ¸¡ç¶æï¼ä¹è¦ç¡®ä¿å¨ä¸»é¡µæ¶ bg-next å¯ç¹å»
        if (isHomePage) {
            DOM.bgNext.style.pointerEvents = 'auto';
            DOM.bgNext.style.zIndex = '1';
        }
        return;
    }

    // å¤çé¦æ¬¡å è½½éä¸»é¡µçæåµ
    if (!state.initialized && !isHomePage) {
        state.initializedOutsideHome = true;
        state.initialized = true;
        StateManager.setState(state);
        DOM.bgNext.style.display = 'none';
        return;
    }

    // å¤çä»éä¸»é¡µé¦æ¬¡åå°ä¸»é¡µçæåµ
    if (isHomePage && state.initializedOutsideHome && state.firstHomeTransition) {
        try {
            const widths = await InitController.init();
            if (!widths) return;

            state.firstHomeTransition = false;
            state.measuredWidths = widths;
            StateManager.setState(state);

            // è®¾ç½®åå§ç¶æ
            initElementStates(true, widths.bgNextWidth, widths.wrapperWidth, false);
            
            // ä½¿ç¨ RAF é¾ç¡®ä¿å¨ç»æ­£ç¡®æ§è¡
            requestAnimationFrame(() => {
                DOM.bgNext.style.opacity = '0';
                DOM.bgNext.style.transform = 'translateX(20px)';
                DOM.bgNext.style.display = 'block';
                requestAnimationFrame(() => {
                    setTransitions();
                    animateElements(true, widths.bgNextWidth, widths.wrapperWidth);
                });
            });
            return;
        } catch (error) {
            console.error('ä¸»é¡µåå§åå¤±è´¥:', error);
            state.firstHomeTransition = false;
            StateManager.setState(state);
            return;
        }
    }

    // å¤çå¸¸è§çé¦é¡µé¦æ¬¡å è½½
    if (state.firstLoad && !state.initialized && isHomePage) {
        try {
            const widths = await InitController.init();
            if (!widths) return;
            
            // ç¡®ä¿DOMå·²åå¤å°±ç»ª
            await new Promise(resolve => {
                if (document.readyState === 'complete') {
                    resolve();
                } else {
                    window.addEventListener('load', resolve, { once: true });
                }
            });
            
            state.initialized = true;
            state.measuredWidths = widths;
            StateManager.setState(state);
            
            // ä½¿ç¨RAFé¾æ§è¡åå§å¨ç»
            requestAnimationFrame(() => {
                initElementStates(true, widths.bgNextWidth, widths.wrapperWidth, true);
                state.firstLoad = false;
                StateManager.setState(state);
                
                requestAnimationFrame(() => {
                    animateElements(true, widths.bgNextWidth, widths.wrapperWidth);
                });
            });
        } catch (error) {
            console.error('åå§åå¤±è´¥:', error);
            state.firstLoad = false;
            StateManager.setState(state);
        }
        return;
    }

    handlePageTransition(isHomePage, state);
};

// åå§åæç« æ é¢è¡ä¸º
const initArticleTitleBehavior = () => {
    DOM.navSearchWrapper.style.overflow = "unset";

    if (window._searchWrapperState) {
        const navTitle = DOM.navSearchWrapper.querySelector(".nav-article-title");
        if (navTitle) {
            navTitle.remove();
        }
        delete DOM.navSearchWrapper.dataset.scrollswap;
        DOM.navSearchWrapper.style.setProperty("--dw", "0");
        window._searchWrapperState = null;
    }

    if (!_iro.land_at_home) {
        const searchWrapperState = {
            state: false,
            navElement: null,
            navTitle: null,
            entryTitle: null,
            titlePadding: 20,
            scrollTimeout: null,
            hideTimeout: null,
            headerElement: null,

            init() {
                this.navTitle = DOM.navSearchWrapper.querySelector(".nav-article-title");
                this.entryTitle = document.querySelector(".entry-title");
                this.navElement = DOM.navSearchWrapper.querySelector("nav");
                this.header = document.querySelector("header");

                if (!this.navTitle) {
                    this.navTitle = document.createElement("div");
                    this.navTitle.classList.add("nav-article-title");
                    this.navTitle.style.opacity = "0";
                    DOM.navSearchWrapper.firstElementChild.insertAdjacentElement(
                        "afterend",
                        this.navTitle
                    );

                    this.header.addEventListener("mouseenter", () => {
                        if (this.hideTimeout) {
                            clearTimeout(this.hideTimeout);
                            this.hideTimeout = null;
                        }
                        if (this.entryTitle && this.entryTitle.getBoundingClientRect().top < 0) {
                            this.hide();
                        }
                    });

                    this.header.addEventListener("mouseleave", () => {
                        if (this.hideTimeout) {
                            clearTimeout(this.hideTimeout);
                        }
                        if (this.entryTitle && this.entryTitle.getBoundingClientRect().top < 0) {
                            this.hideTimeout = setTimeout(() => {
                                this.show();
                                this.hideTimeout = null;
                            }, 3000);
                        }
                    });

                    this.navElement.addEventListener("transitionend", (event) => {
                        if (event.target !== this.navElement && event.target !== this.header) return;
                        this.navTitle.style.opacity = window.getComputedStyle(this.navElement).transform == "none" ? "0" : "1";
                        if (document.querySelector(".entry-title")) {
                            DOM.navSearchWrapper.style.overflow = window.getComputedStyle(this.navElement).transform === "none" ? "unset" : "hidden";
                        }
                    });

                    this.navElement.addEventListener("transitionstart", (event) => {
                        if (event.target !== this.navElement && event.target !== this.header) return;
                        if (document.querySelector(".entry-title")) {
                            DOM.navSearchWrapper.style.overflow = "hidden";
                        }
                        this.navTitle.style.opacity = "1";
                    });
                }
                this.updateTitle();
            },

            updateTitle() {
                if (this.entryTitle) {
                    this.navTitle.textContent = this.entryTitle.textContent;
                    this.navTitle.style.display = "block";
                } else {
                    this.navTitle.style.display = "none";
                }
            },

            show() {
                if (this.state || !this.entryTitle) return;
                const navSearchWrapper = DOM.navSearchWrapper;
                navSearchWrapper.dataset.scrollswap = "true";

                requestAnimationFrame(() => {
                    // åå»ºä¸´æ¶å¯¼èªå®¹å¨
                    const tempNav = document.createElement('div');
                    tempNav.style.cssText = `
                        position: absolute;
                        visibility: hidden;
                        white-space: nowrap;
                        display: flex;
                        align-items: center;
                        padding: ${window.getComputedStyle(this.navElement).padding};
                        margin: ${window.getComputedStyle(this.navElement).margin};
                        gap: ${window.getComputedStyle(this.navElement).gap};
                    `;
                    document.body.appendChild(tempNav);

                    // åéå¯¼èªé¡¹å¹¶ä¿æå®æ´æ ·å¼
                    const menuItems = Array.from(this.navElement.children);
                    menuItems.forEach(item => {
                        const clone = item.cloneNode(true);
                        const computedStyle = window.getComputedStyle(item);
                        clone.style.cssText = Array.from(computedStyle).reduce((str, prop) => {
                            return `${str}${prop}:${computedStyle.getPropertyValue(prop)};`;
                        }, '');
                        tempNav.appendChild(clone);
                    });
                    
                    const actualNavWidth = Math.ceil(tempNav.getBoundingClientRect().width);
                    
                    // åå»ºä¸´æ¶æ é¢å®¹å¨
                    const tempTitle = document.createElement('div');
                    const titleStyle = window.getComputedStyle(this.navTitle);
                    tempTitle.style.cssText = `
                        position: absolute;
                        visibility: hidden;
                        white-space: nowrap;
                        font-size: ${titleStyle.fontSize};
                        font-family: ${titleStyle.fontFamily};
                        font-weight: ${titleStyle.fontWeight};
                        letter-spacing: ${titleStyle.letterSpacing};
                        padding: ${titleStyle.padding};
                        margin: ${titleStyle.margin};
                    `;
                    tempTitle.textContent = this.navTitle.textContent;
                    document.body.appendChild(tempTitle);
                    
                    const actualTitleWidth = Math.ceil(tempTitle.getBoundingClientRect().width);
                    
                    // ç´æ¥ä½¿ç¨å®½åº¦å·®å¼ï¼ä¸åæ·»å è¡¥å¿ç©ºé´
                    const deltaWidth = actualTitleWidth - actualNavWidth;
                    
                    navSearchWrapper.style.setProperty("--dw", `${deltaWidth}px`);

                    // æ¸çä¸´æ¶åç´ 
                    document.body.removeChild(tempNav);
                    document.body.removeChild(tempTitle);
                });
                this.state = true;
            },

            hide() {
                if (!this.state) return;
                const navSearchWrapper = DOM.navSearchWrapper;
                delete navSearchWrapper.dataset.scrollswap;
                navSearchWrapper.style.setProperty("--dw", "0");
                if (document.querySelector(".entry-title")) {
                    navSearchWrapper.style.overflow = "unset";
                }
                this.state = false;
            },

            handleScroll() {
                // ä½¿ç¨ RAF ä¼åæ»å¨æ§è½
                if (!this.scrollRAF) {
                    this.scrollRAF = requestAnimationFrame(() => {
                        if (this.entryTitle) {
                            const rect = this.entryTitle.getBoundingClientRect();
                            if (rect.top < 0) {
                                this.show();
                            } else {
                                this.hide();
                            }
                        }
                        this.scrollRAF = null;
                    });
                }
            },
        };

        searchWrapperState.init();

        const scrollHandler = () => searchWrapperState.handleScroll();
        window.addEventListener("scroll", scrollHandler, { passive: true });
        window.addEventListener("resize", () => searchWrapperState.show(), {
            passive: true,
        });

        scrollHandler();

        window._searchWrapperState = searchWrapperState;
    } else {
        requestAnimationFrame(() => {
            DOM.navSearchWrapper.style.overflow = "unset";
        });
    }

    // å¢å å»¶è¿æ£æµ
    setTimeout(() => {
        if(window._searchWrapperState){
            window._searchWrapperState.handleScroll();
            // å¼ºå¶éç®å®½åº¦
            window._searchWrapperState.show(); 
        }
    }, 300); // ç­å¾æµè§å¨æ»å¨æ¢å¤
};

// åå§åææå¨ç»
const initAnimations = () => {
    StateManager.init();
    showBgNext();
    initArticleTitleBehavior();
};

// ä¼åçäºä»¶çå¬å¨
const addEventListeners = () => {
    const events = [
        ["pjax:send", () => {
            WidthCalculator.clearCache();
            // æ¸çä¹åçå¨ç»ç¶æ
            if (window._searchWrapperState) {
                if (window._searchWrapperState.hideTimeout) {
                    clearTimeout(window._searchWrapperState.hideTimeout);
                }
                if (window._searchWrapperState.scrollRAF) {
                    cancelAnimationFrame(window._searchWrapperState.scrollRAF);
                }
                window._searchWrapperState.state = false;
            }
            
            StateManager.update({
                lastPageWasHome: location.pathname === "/" || location.pathname === "/index.php",
                isTransitioning: false // å¼ºå¶éç½®è¿æ¸¡ç¶æ
            });
        }],
        ["pjax:complete", () => {
            requestAnimationFrame(() => {
                // ç¡®ä¿ææç¶æéç½®
                DOM.navSearchWrapper.style.overflow = "unset";
                DOM.navSearchWrapper.style.width = "auto";
                delete DOM.navSearchWrapper.dataset.scrollswap;
                DOM.navSearchWrapper.style.setProperty("--dw", "0");
                
                showBgNext();
                if (window._searchWrapperState) {
                    window._searchWrapperState.init();
                    window._searchWrapperState.handleScroll();
                } else {
                    initArticleTitleBehavior();
                }
            });
        }],
        ["DOMContentLoaded", initAnimations],
        ['popstate', () => {
            const isHomePage = location.pathname === "/" || location.pathname === "/index.php";
            if (isHomePage) {
                StateManager.clear();
                StateManager.init();
                showBgNext();
            }
        }]
    ];

    events.forEach(([event, handler]) => {
        document.addEventListener(event, handler);
    });
};

// åå§åæ¶è°ç¨äºä»¶çå¬å¨è®¾ç½®
addEventListeners();

// æ°å¢å®½åº¦æµéå·¥å·
const WidthCalculator = {
    cache: new Map(),
    
    async measure(element, options = {}) {
        if (!element) return 0;
        
        const cacheKey = element.id || element.className;
        if (options.useCache && this.cache.has(cacheKey)) {
            return this.cache.get(cacheKey);
        }

        const clone = element.cloneNode(true);
        clone.style.cssText = `
            position: fixed !important;
            visibility: hidden !important;
            display: block !important;
            transform: none !important;
            transition: none !important;
            animation: none !important;
            opacity: 0 !important;
            pointer-events: none !important;
            z-index: -9999 !important;
            ${options.additionalStyles || ''}
        `;
        
        document.body.appendChild(clone);
        
        // ç­å¾å å¸§ä»¥ç¡®ä¿æ ·å¼åºç¨å®æ
        await new Promise(resolve => {
            let frames = 3;
            function waitFrames() {
                if (--frames <= 0) {
                    resolve();
                } else {
                    requestAnimationFrame(waitFrames);
                }
            }
            requestAnimationFrame(waitFrames);
        });

        const rect = clone.getBoundingClientRect();
        const width = Math.ceil(rect.width);
        
        document.body.removeChild(clone);
        
        if (options.useCache) {
            this.cache.set(cacheKey, width);
        }
        
        return width;
    },

    clearCache() {
        this.cache.clear();
    }
};

// æ°å¢åå§åæ§å¶å¨
const InitController = {
    initialized: false,
    initializing: false,
    queue: [],
    
    async init() {
        if (this.initialized || this.initializing) return;
        this.initializing = true;
        
        // ç¡®ä¿å­ä½å è½½å®æ
        await document.fonts.ready;
        // å¢å å»¶è¿ç¡®ä¿å¸å±ç¨³å®
        await new Promise(resolve => setTimeout(resolve, 200));
        
        // å¼ºå¶éæ°å¸å±å¹¶æµé
        const measure = async () => {
            // ä¿å­åå§ç¶æ
            const originalStyles = {
                wrapper: DOM.navSearchWrapper.style.cssText,
                bgNext: DOM.bgNext.style.cssText,
                searchbox: DOM.searchbox ? DOM.searchbox.style.cssText : '',
                divider: DOM.divider ? DOM.divider.style.cssText : ''
            };
            
            // éç½®æææ ·å¼ä»¥è·ååç¡®æµé
            DOM.navSearchWrapper.style.cssText = `
                overflow: hidden !important;
                width: auto !important;
                transition: none !important;
                transform: none !important;
            `;
            
            DOM.bgNext.style.cssText = `
                display: none !important;
                transition: none !important;
                transform: none !important;
            `;
            
            if (DOM.searchbox) DOM.searchbox.style.visibility = 'hidden';
            if (DOM.divider) DOM.divider.style.visibility = 'hidden';
            
            // å¼ºå¶éæ
            void DOM.navSearchWrapper.offsetWidth;
            
            // è·ååºç¡å®½åº¦
            let wrapperWidth = Math.ceil(DOM.navSearchWrapper.getBoundingClientRect().width);
            
            // æµé bg-next
            DOM.bgNext.style.cssText = `
                position: relative !important;
                visibility: visible !important;
                display: block !important;
                opacity: 0 !important;
                transform: none !important;
                transition: none !important;
            `;
            
            void DOM.bgNext.offsetWidth;
            
            const bgWidth = Math.ceil(DOM.bgNext.getBoundingClientRect().width);
            const gap = parseFloat(getComputedStyle(DOM.navSearchWrapper).gap) || 0;
            const finalBgWidth = Math.ceil(bgWidth + gap);
            
            // æ¢å¤åå§æ ·å¼
            DOM.navSearchWrapper.style.cssText = originalStyles.wrapper;
            DOM.bgNext.style.cssText = originalStyles.bgNext;
            if (DOM.searchbox) DOM.searchbox.style.cssText = originalStyles.searchbox;
            if (DOM.divider) DOM.divider.style.cssText = originalStyles.divider;
            
            return {
                bgNextWidth: finalBgWidth,
                wrapperWidth: wrapperWidth
            };
        };
        
        const measurements = await measure();
        
        // äºæ¬¡ç¡®è®¤æµé
        await new Promise(resolve => requestAnimationFrame(resolve));
        const secondMeasure = await measure();
        
        // å¦æä¸¤æ¬¡æµéå·®å¼è¿å¤§ï¼ä½¿ç¨ç¬¬äºæ¬¡çç»æ
        const finalMeasurements = {
            bgNextWidth: Math.abs(measurements.bgNextWidth - secondMeasure.bgNextWidth) > 2 
                ? secondMeasure.bgNextWidth 
                : measurements.bgNextWidth,
            wrapperWidth: Math.abs(measurements.wrapperWidth - secondMeasure.wrapperWidth) > 2
                ? secondMeasure.wrapperWidth
                : measurements.wrapperWidth
        };
        
        this.initialized = true;
        this.initializing = false;
        
        return finalMeasurements;
    }
};

// æ·»å æµè§å¨æ£æµå·¥å·
const BrowserDetect = {
    isWebKit: () => {
        return 'WebkitAppearance' in document.documentElement.style;
    }
}
};//iro_nav function

//ä»¥ä¸ä»æ°çå¯¼èªæ ï¼ä»¥ä¸æ¯éç¨é¨å
document.addEventListener("DOMContentLoaded", () => {

    //é²æ­¢å­èåéå­å å 
    const menuItems = document.querySelectorAll('nav .menu > li');
    let activeSubMenu = null;

    menuItems.forEach(item => {
        const subMenu = item.querySelector('.sub-menu');

        if (!subMenu) return;

        //é¼ æ ç§»å¥æ¶æ¿æ´»å­èå
        item.addEventListener('mouseenter', () => {
            if (activeSubMenu && activeSubMenu !== subMenu) {
                //æä¸ä»æä¸ä¸ªæ¿æ´»
                activeSubMenu.classList.remove('active');
            }

            //æ´æ°å¹¶æ¿æ´»å½åå­èå
            subMenu.classList.add('active');
            activeSubMenu = subMenu;
        });
    });
    //æ¾å å ç»æ

    //å­èåå¯¹é½
    const subMenus = document.querySelectorAll("nav .menu > li .sub-menu");

    subMenus.forEach(subMenu => {
        const MainMenu = subMenu.parentElement;

        // è·åæ¸²æåçå®½åº¦
        const MainMenuWidth = MainMenu.getBoundingClientRect().width;
        const subMenuWidth = subMenu.getBoundingClientRect().width;

        // åç§»è®¡ç®ï¼ç¡®ä¿å­èåå±ä¸­
        const offsetX = (subMenuWidth - MainMenuWidth) / 2;

        // è®¾ç½®åå§æ ·å¼
        const BasicSubMenuStyle = `translateY(-10px) translateX(${offsetX}px)`;
        subMenu.style.transform = BasicSubMenuStyle;

        // è®¾ç½®åç§»é
        MainMenu.addEventListener("mouseenter", () => {
            subMenu.style.transform = `translateY(0) translateX(${offsetX}px)`;
        });
        MainMenu.addEventListener("mouseleave", () => {
            subMenu.style.transform = BasicSubMenuStyle;
        });
    });
    //å­èåå¯¹é½ç»æ

    //ä»¥ä¸æ¯çªå±/ç§»å¨ç«¯éç¨é¨å
    //ç§»å¨ç«¯èåå¼å³
    //éç¨é¨å
    let moNavButton = document.querySelector(".mo-nav-button");
    let moTocButton = document.querySelector(".mo-toc-button");
    let moNavMenu   = document.querySelector(".mobile-nav");
    let moTocMenu   = document.querySelector(".mo_toc_panel");
    let moHeader    = document.querySelector(".site-header");
    let navTransitionHandler = null;
    let panelTransitionHandler = null;

    let panelOrderAnime = null;

    moUserMenu = document.querySelector(".mo-user-menu");
    if (!moUserMenu) {
        TocButtonStat ();

        function TocButtonStat () {
            document.addEventListener("tocEvent",function(event){ // page/index.js ç®å½çæäºä»¶
                
                let haveToc = document.querySelector("#main-container .toc-container .toc");
                let haveContent = event.detail;

                if (haveToc && haveContent) { // ä¸æ¹ç¨æ·æ åç®å½äºéä¸ï¼æ­¤å¤æ¯æ²¡æç¨æ·æ è¿æ²¡æç®å½çæåµ
                    moTocButton.style.transform = 'translateY(0)';
                } else {
                    moTocButton.style.transform = 'translateY(-100%)';
                }

            })
        }

        document.addEventListener('pjax:complete', function() {
            TocButtonStat ();
        });
    }

    //å¨ç»çå¬
    function isAnyPanelOpen() {
        return moNavMenu.classList.contains("open") || moTocMenu.classList.contains("open");
    }

    function isHeaderHover() {
        const bgColor = getComputedStyle(moHeader).backgroundColor;
        return bgColor !== "transparent" && bgColor !== "rgba(0, 0, 0, 0)"; //ä¸éæå³è§ä¸ºHover
    }

    function openMenu(panel, button) {

        if (isHeaderHover()) { //hoverä¼äº§çèæ¯å¨ç»ï¼å¹²æ°ç¸å³åè½ï¼ä½æ¯æ éå¤æ­å¨ç»ååï¼ç´æ¥å¼åºå³å¯
            panel.classList.add("open");
            button.classList.add("open");
            moHeader.classList.add("bg");
            return;
        }

        if (navTransitionHandler) {
            moHeader.removeEventListener("transitionend", navTransitionHandler);
            navTransitionHandler = null;
            panel.classList.add("open");
            button.classList.add("open");
            moHeader.classList.add("bg");
            return;
        }

        // åç»å¯¼èªæ æ·»å èæ¯
        if (!moHeader.classList.contains("bg")) {
            moHeader.classList.add("bg");
            button.classList.add("open");
            navTransitionHandler = function(e) {
                if (e.propertyName === "background-color") {
                    panel.classList.add("open");
                    moHeader.removeEventListener("transitionend", navTransitionHandler);
                    navTransitionHandler = null;
                }
            };
            moHeader.addEventListener("transitionend", navTransitionHandler);
        } else {
            // å·²æèæ¯
            panel.classList.add("open");
            button.classList.add("open");
        }
    }

    function closeMenu(panel, button,CloseDirect = false) {

        if (CloseDirect){ //ç´æ¥å³é­ï¼hoverä¸éè¦èèèæ¯å¨ç»é¡ºåº
            panel.classList.remove("open");
            button.classList.remove("open");
            moHeader.classList.remove("bg");
            return;
        } 

        if (panelTransitionHandler) {
            panel.removeEventListener("transitionend", panelTransitionHandler);
            panelTransitionHandler = null;
            if (!isAnyPanelOpen()) {
                moHeader.classList.remove("bg");
            }
            return;
        }

        panel.classList.remove("open");
        button.classList.remove("open");
    
        panelTransitionHandler = function(e) {
            if (e.propertyName === "max-height") {
                // ææé¢æ¿é½å³é­åææ¤éå¯¼èªæ èæ¯
                if (!isAnyPanelOpen()) {
                    moHeader.classList.remove("bg");
                }
                panel.removeEventListener("transitionend", panelTransitionHandler);
                panelTransitionHandler = null;
            }
        };
        panel.addEventListener("transitionend", panelTransitionHandler);
    }

    function closeThenOpen(oldPanel, newPanel) {
        let oldButton, newButton;
        // æ ¹æ®é¢æ¿å¤æ­å¯¹åºæé®
        if (oldPanel === moNavMenu) {
            oldButton = moNavButton;
        } else if (oldPanel === moTocMenu) {
            oldButton = moTocButton;
        }
        
        if (newPanel === moNavMenu) {
            newButton = moNavButton;
        } else if (newPanel === moTocMenu) {
            newButton = moTocButton;
        }

        closeMenu(oldPanel,oldButton);
        banAllButton(); //å¨ç»æé´ç¦æ­¢äº¤äº
        panelOrderAnime = function(e) {
            if (e.propertyName === "max-height") {
                oldPanel.removeEventListener("transitionend", panelOrderAnime);
                openMenu(newPanel, newButton);
                activeAllButton();
            }
        }
        oldPanel.addEventListener("transitionend", panelOrderAnime);
    }

    function banAllButton () {
        moNavButton.style.pointerEvents = "none";
        moTocButton.style.pointerEvents = "none";
    }
    function activeAllButton() {
        moNavButton.style.pointerEvents = "auto";
        moTocButton.style.pointerEvents = "auto";
    }

    // é¢æ¿
    moNavButton.addEventListener("click", function (event) {
        event.stopPropagation();

        if (moTocMenu.classList.contains("open")) {
            closeThenOpen(moTocMenu,moNavMenu);
            return;
        }
        if (moNavMenu.classList.contains("open")) {
            closeMenu(moNavMenu, moNavButton,isHeaderHover());
        } else {
            openMenu(moNavMenu, moNavButton);
        }
    });

    moTocButton.addEventListener("click", function (event) {
        event.stopPropagation();

        if (moNavMenu.classList.contains("open")) {
            closeThenOpen(moNavMenu,moTocMenu);
            generateMoToc();
            return;
        }
        if (moTocMenu.classList.contains("open")) {
            closeMenu(moTocMenu, moTocButton,isHeaderHover());
        } else {
            openMenu(moTocMenu, moTocButton);
            generateMoToc();
        }
    });

    let moUserOption = document.querySelector(".mo_toc_panel .mo-user-options");
    function generateMoToc() {
        //å¤å¶èå
        let mainToc = document.querySelector("#main-container .toc-container .toc");
        let headToc = document.querySelector(".site-header .mo_toc_panel .mo_toc");

        if (mainToc && headToc) { //é½å­å¨
            if (mainToc.hasChildNodes()) { //ä¸ä¸ºç©º
                tocContent = mainToc.cloneNode(true); //å¤å¶
                moUserOption.style.display = "none"; //éèç¨æ·æ å¹¶æ¾ç¤ºç®å½
                headToc.style.display = ""; 

                tocContent.querySelectorAll("li").forEach(li => { //éåå±çº§
                    let subol = li.querySelector("ol")
                    if (subol) {
                        //å«å­ç®å½
                        li.classList.add("have-child");

                        subol.classList.remove('is-collapsible');
                        subol.classList.remove('is-collapsed');
                    }
                });

                tocContent.className = "mo-toc-content"; 
                tocContent.removeAttribute("style");
                headToc.innerHTML = ""; //æ¸ç©ºç®æ å®¹å¨ï¼é²æ­¢éå¤
                headToc.appendChild(tocContent);
                let activeli = headToc.querySelector(".is-active-li") || headToc.querySelector("li"); //æ»å¨è³tocbotçé«äº®è¿åº¦
                if (activeli) {
                    activeli.scrollIntoView({ block: "center" });
                }
            } else { //ç®å½ä¸ºç©º
                if (headToc) {
                    headToc.style.display = "none"; //éèç®å½
                }
                moUserOption.style.display = ""; //å±ç¤ºç¨æ·æ 
            }
        } else { //æ²¡æç®å½
            if (headToc) {
                headToc.style.display = "none";
            }
            moUserOption.style.display = "";
        }
    }

    //äºçº§èå
    document.querySelectorAll(".open_submenu").forEach(function (toggle) {
        toggle.addEventListener("click", function (event) {
            event.stopPropagation();

            let parentLi = this.closest("li");
            let currentSubMenu = parentLi.querySelector(".sub-menu");

            //äºæ¥
            document.querySelectorAll(".sub-menu.open").forEach(otherSubMenu => {
                if (otherSubMenu !== currentSubMenu) {
                    otherSubMenu.classList.remove("open");
                    let otherToggle = otherSubMenu.closest("li").querySelector(".open_submenu");
                    if (otherToggle) {
                        otherToggle.classList.remove("open");
                    }
                }
            });

            if (currentSubMenu) {
                currentSubMenu.classList.toggle("open");
                this.classList.toggle("open");
            }
        });
    });

    // ç¹å»éé¡¹å³é­
    document.querySelectorAll(".mobile-nav a, .mo_toc_panel a").forEach(link => {
        link.addEventListener("click", () => {
                closeMenu(moNavMenu, moNavButton);
                closeMenu(moTocMenu, moTocButton);
        });
    });

    // ç¹å»ç©ºç½å¤å³é­
    document.addEventListener("click", function (event) {
        let navButton = document.querySelector(".mo-nav-button");
        let tocButton = document.querySelector(".mo-toc-button");

        if (
            moNavMenu.classList.contains("open") &&
            !moNavMenu.contains(event.target) &&
            !navButton.contains(event.target)
        ) {
            closeMenu(moNavMenu, navButton,false);

            moNavMenu.removeEventListener("transitionend", panelOrderAnime);
            moTocMenu.removeEventListener("transitionend", panelOrderAnime);
            activeAllButton();
        }

        if (
            moTocMenu.classList.contains("open") &&
            !moTocMenu.contains(event.target) &&
            !tocButton.contains(event.target)
        ) {
            closeMenu(moTocMenu, tocButton,false);

            moNavMenu.removeEventListener("transitionend", panelOrderAnime);
            moTocMenu.removeEventListener("transitionend", panelOrderAnime);
            activeAllButton();
        }

        if (
            !moNavMenu.contains(event.target) &&
            !moTocMenu.contains(event.target) &&
            !navButton.contains(event.target) &&
            !tocButton.contains(event.target)
        ) {
            moNavMenu.classList.remove("open");
            moTocMenu.classList.remove("open");
            navButton.classList.remove("open");
            tocButton.classList.remove("open");
            moHeader.removeEventListener("transitionend", navTransitionHandler);
            moNavMenu.removeEventListener("transitionend", panelTransitionHandler);
            moTocMenu.removeEventListener("transitionend", panelTransitionHandler);
            navTransitionHandler = null;
            panelTransitionHandler = null;

            moNavMenu.removeEventListener("transitionend", panelOrderAnime);
            moTocMenu.removeEventListener("transitionend", panelOrderAnime);
            activeAllButton();
        }

        // å³é­ææå±å¼çäºçº§èå
        document.querySelectorAll(".sub-menu.open").forEach(function (subMenu) {
            if (!subMenu.contains(event.target)) {
                subMenu.classList.remove("open");
                let submenuToggle = subMenu.closest("li").querySelector(".open_submenu");
                if (submenuToggle) {
                    submenuToggle.classList.remove("open");
                }
            }
        });
    });

    //èªå¨æ¶èµ·æç´¢çé¢
    let moSearchInput = document.querySelector(".mo-menu-search .search-input");
    if (moSearchInput) {
        function moSearchClose () {
            moSearchInput.blur();
            closeMenu(moNavMenu, moNavButton);
        }
        moSearchInput.addEventListener("focus", function() {
            document.addEventListener('pjax:complete', moSearchClose);
        });
        moSearchInput.addEventListener("blur", function() {
            document.removeEventListener("pjax:complete", moSearchClose);
        });
    }

    //ä¸é¢æ¯èªå¨æ¶èµ·ãå±å¼å¯¼èªæ é¨å
    let lastScrollTop = 0;
    // éå¼
    const scrollThreshold = document.documentElement.scrollHeight * 0.01;
    
    // æ»å¨æ¢å¤æ£æµ
    let isRestoringScroll = false;
    window.addEventListener('scroll', function restoreScrollCheck() {
        if (!isRestoringScroll && (window.pageYOffset > 0)) {
            isRestoringScroll = true;
            setTimeout(() => {
                if (window._searchWrapperState) {
                    window._searchWrapperState.handleScroll();
                    window._searchWrapperState.show(); // å¼ºå¶éç®å®½åº¦
                }
            }, 100);
            window.removeEventListener('scroll', restoreScrollCheck);
        }
    }, { passive: true });

    window.addEventListener("scroll", function () {

        if (window.innerWidth < 860) {

            let moScrollTop = window.scrollY || document.documentElement.scrollTop;

            if (moScrollTop > scrollThreshold) {
                if (moScrollTop > lastScrollTop) {
                    // åä¸æ»å¨
                    if (navTransitionHandler) {
                        moHeader.removeEventListener("transitionend", navTransitionHandler);
                        navTransitionHandler = null;
                    }

                    if (panelTransitionHandler) {
                        moNavMenu.removeEventListener("transitionend", panelTransitionHandler);
                        moTocMenu.removeEventListener("transitionend", panelTransitionHandler);
                        panelTransitionHandler = null;
                    }

                    moHeader.classList.add("mo-hide");
                    moHeader.classList.remove("bg");
                    moNavMenu.classList.remove("open");
                    moNavButton.classList.remove("open");
                    moTocMenu.classList.remove("open");
                    moTocButton.classList.remove("open");

                    moNavMenu.removeEventListener("transitionend", panelOrderAnime); //ç§»é¤å¨ç»çå¬å¹¶éæ°æ¿æ´»æé®
                    moTocMenu.removeEventListener("transitionend", panelOrderAnime);
                    activeAllButton();

                    // åæ¶å³é­ææå±å¼çäºçº§èå
                    document.querySelectorAll(".mobile-nav .sub-menu.open").forEach(function (subMenu) {
                        subMenu.classList.remove("open");
                    });
                    document.querySelectorAll(".mobile-nav .open_submenu.open").forEach(function (toggle) {
                        toggle.classList.remove("open");
                    });
                } else {
                    // åä¸æ»å¨
                    moHeader.classList.remove("mo-hide");
                    moHeader.classList.add("bg");
                }
            } else {
                // æ»å¨è·ç¦»å°äºéå¼
                moHeader.classList.remove("mo-hide");
            }
            if (moScrollTop <= 0 && !isAnyPanelOpen()) {
                moHeader.classList.remove("bg");
            }
            
            lastScrollTop = moScrollTop;
        }
    });
    moHeader.classList.remove("bg");
});