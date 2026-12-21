(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', function () {
        navigator.serviceWorker.register('/solarflow_native/service-worker.js', {
            scope: '/solarflow_native/'
        }).then(function (registration) {
            console.info('SolarFlow service worker ready:', registration.scope);
        }).catch(function (error) {
            console.error('SolarFlow service worker registration failed:', error);
        });
    });
}());
