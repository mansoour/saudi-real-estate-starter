import { ALERTS_ALARM, checkAlerts, openAlert, scheduleAlerts } from './alerts';
import { applyUpdates, followLanguage, setRemovalPage, welcome } from './lifecycle';

/**
 * The background service worker: a check for new notifications every 15 minutes (a count on the
 * icon and a desktop alert for new ones), the welcome page on install, the removal page, and
 * updates applied as soon as Chrome has them. It never reads or changes the pages you visit.
 */
chrome.runtime.onInstalled.addListener((details) => {
    void scheduleAlerts();
    void checkAlerts();
    void setRemovalPage();
    void welcome(details);
});

chrome.runtime.onStartup.addListener(() => {
    void scheduleAlerts();
    void checkAlerts();
    void setRemovalPage();
});

applyUpdates();
followLanguage();

chrome.alarms.onAlarm.addListener((alarm) => {
    if (alarm.name === ALERTS_ALARM) {
        void checkAlerts();
    }
});

chrome.notifications.onClicked.addListener((id) => void openAlert(id));
