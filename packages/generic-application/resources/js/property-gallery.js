import GLightbox from 'glightbox';
import 'glightbox/dist/css/glightbox.css';

// This entry is loaded only by the property detail page. Vite serves both the
// library and its styles locally; module scripts execute after HTML parsing.
// Gallery anchors explicitly use data-type="image", so signed/extensionless
// photo URLs cannot trigger the library's optional remote video-player loader.
if (document.querySelector('.glightbox')) {
    GLightbox({
        selector: '.glightbox',
        touchNavigation: true,
        loop: true,
        autoplayVideos: true,
    });
}
