import { initToggles } from './ui/toggle';
import { initConditionals } from './ui/conditional';
import { initRepeaters } from './ui/repeater';
import { initConfirms } from './ui/confirm';
import { initBackHistoryGuard } from './ui/back-history';
import { initAutosubmit } from './ui/autosubmit';
import { initCopyButtons } from './ui/copy';
import { initWishlist } from './ui/wishlist';
import { initPreset } from './ui/preset';
import { initBookingEstimate } from './ui/booking-estimate';
import { initChat } from './ui/chat';

initBackHistoryGuard(); // must run before the page is shown, not on DOMContentLoaded

document.addEventListener('DOMContentLoaded', () => {
    initToggles();
    initConditionals();
    initRepeaters();
    initConfirms();
    initAutosubmit();
    initCopyButtons();
    initWishlist();
    initPreset();
    initBookingEstimate();
    initChat();
});
