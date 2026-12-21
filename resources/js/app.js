import './bootstrap';
import './image-compress';
import './wizard';
import './toggle';
import './view-on-site';
import './tooltip';
import './slug';
import './inline-slug';
import './image-upload';
import './ai-image';
import './image-center';
import './image-zoom';
import './mailbox';
import './activity-form';
import './repeater';
import './faq-bulk';
import './review-bulk';
import './dropdown';
import './filter-select';
import './sortable-cards';
import './page-sections';
import './confirm-dialog';
import './live-refresh';
import './translation-jobs';
import './notifications';
import './header-stats';

// Zengin metin editörü sadece gereken sayfalarda yüklensin
if (document.querySelector('[data-rich-editor]')) {
    import('./rich-editor');
}
// Sıcaklık haritası sadece kendi sayfasında
if (document.querySelector('[data-heatmap]')) {
    import('./heatmap');
}
if (document.querySelector('[data-replay]')) {
    import('./replay');
}
// Analitik sayfası canlı yenilenir (sayılar döner, yeni ziyaretçi kayarak gelir)
if (document.querySelector('[data-live-analytics]')) {
    import('./analytics-live');
}
// Grafik kütüphanesi sadece analitik sayfasında yüklensin
if (document.getElementById('analytics-chart')) {
    import('./analytics-chart');
}
// Social Media sayfası: büyük görsel penceresi ve açılmayan görsel göstergesi
if (document.querySelector('[data-social-lightbox]')) {
    import('./social-media');
}
