const menuToggle = document.querySelector('[data-menu-toggle]');
const navigation = document.querySelector('#primary-navigation');

const heroCarousel = document.querySelector('#home-hero');

if (heroCarousel && window.bootstrap && window.bootstrap.Carousel) {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const carouselOptions = {
        interval: 6000,
        pause: false,
    };

    if (!prefersReducedMotion) {
        carouselOptions.ride = 'carousel';
    }

    const carousel = new window.bootstrap.Carousel(heroCarousel, carouselOptions);
    const toggleButton = heroCarousel.querySelector('[data-hero-toggle]');

    if (toggleButton) {
        const toggleIcon = toggleButton.querySelector('[data-hero-toggle-icon]');
        const toggleLabel = toggleButton.querySelector('[data-hero-toggle-label]');
        const pauseLabel = toggleButton.getAttribute('aria-label');
        const playLabel = toggleButton.dataset.playLabel;
        let isPaused = prefersReducedMotion;

        if (isPaused) {
            toggleButton.setAttribute('aria-label', playLabel);
            toggleLabel.textContent = playLabel;
            toggleIcon.textContent = '▶';
        }

        toggleButton.addEventListener('click', () => {
            isPaused = !isPaused;
            if (isPaused) {
                carousel.pause();
            } else {
                carousel.cycle();
            }

            const label = isPaused ? playLabel : pauseLabel;
            toggleButton.setAttribute('aria-label', label);
            toggleLabel.textContent = label;
            toggleIcon.textContent = isPaused ? '▶' : 'Ⅱ';
        });
    }
}

if (menuToggle && navigation) {
    const closeMenu = () => {
        menuToggle.setAttribute('aria-expanded', 'false');
        navigation.classList.remove('is-open');
    };

    menuToggle.addEventListener('click', () => {
        const isOpen = menuToggle.getAttribute('aria-expanded') === 'true';
        menuToggle.setAttribute('aria-expanded', String(!isOpen));
        navigation.classList.toggle('is-open', !isOpen);
    });

    navigation.addEventListener('click', (event) => {
        if (event.target instanceof HTMLAnchorElement) {
            closeMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu();
            menuToggle.focus();
        }
    });
}

const galleryDialog = document.querySelector('[data-gallery-dialog]');

if (galleryDialog instanceof HTMLDialogElement) {
    const galleryTriggers = Array.from(document.querySelectorAll('[data-gallery-open]'));
    const galleryImage = galleryDialog.querySelector('[data-gallery-viewer]');
    const galleryCaption = galleryDialog.querySelector('[data-gallery-caption]');
    const closeButton = galleryDialog.querySelector('[data-gallery-close]');
    const previousButton = galleryDialog.querySelector('[data-gallery-previous]');
    const nextButton = galleryDialog.querySelector('[data-gallery-next]');
    let activePhoto = 0;

    const showPhoto = (index) => {
        activePhoto = (index + galleryTriggers.length) % galleryTriggers.length;
        const trigger = galleryTriggers[activePhoto];
        const alt = trigger.dataset.galleryAlt || '';

        galleryImage.src = trigger.dataset.gallerySrc;
        galleryImage.alt = alt;
        galleryCaption.textContent = `${alt} · ${activePhoto + 1} ${galleryDialog.dataset.galleryOf} ${galleryTriggers.length}`;
    };

    galleryTriggers.forEach((trigger, index) => {
        trigger.addEventListener('click', () => {
            showPhoto(index);
            galleryDialog.showModal();
        });
    });

    closeButton.addEventListener('click', () => galleryDialog.close());
    previousButton.addEventListener('click', () => showPhoto(activePhoto - 1));
    nextButton.addEventListener('click', () => showPhoto(activePhoto + 1));

    galleryDialog.addEventListener('click', (event) => {
        if (event.target === galleryDialog) {
            galleryDialog.close();
        }
    });

    galleryDialog.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft') {
            showPhoto(activePhoto - 1);
        } else if (event.key === 'ArrowRight') {
            showPhoto(activePhoto + 1);
        }
    });
}
