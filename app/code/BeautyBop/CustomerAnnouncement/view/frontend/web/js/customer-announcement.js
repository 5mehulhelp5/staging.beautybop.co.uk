define([], function () {
    'use strict';

    return function (config, element) {
        var announcementId = element.getAttribute('data-announcement-id');
        var storageKey = 'bb_customer_announcement_dismissed';
        var closeButton = element.querySelector(
            '.bb-customer-announcement__close'
        );

        if (!announcementId) {
            return;
        }

        try {
            if (localStorage.getItem(storageKey) === announcementId) {
                element.hidden = true;
                return;
            }
        } catch (error) {
            // Storage may be unavailable in some browsers.
        }

        if (closeButton) {
            closeButton.addEventListener('click', function () {
                element.hidden = true;

                try {
                    localStorage.setItem(storageKey, announcementId);
                } catch (error) {
                    // Allow dismissal even without local storage.
                }
            });
        }
    };
});
