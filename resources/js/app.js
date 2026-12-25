/*
 * Teezaar · Saudi Real Estate Starter
 * Copyright (c) 2026 Mansoour · https://mansoour.com · me@mansoour.com
 *
 * Please keep this copyright notice and the "Developed by Mansoour" credit in the site
 * footer. Do not remove them from the code or the pages.
 */
import Alpine from 'alpinejs';
import { stylingEditor } from './styling-editor';
import { heroEditor } from './hero-editor';
import { footerEditor } from './footer-editor';
import { startFooterSeal } from './footer-seal';
import { startFloatingActions } from './floating-actions';
import { startPageLoader } from './page-loader';
import { markdownEditor } from './markdown-editor';
import { startMotion } from './motion';
import { startHomepage } from './homepage';
import { startHero } from './hero';
import { startHeroLogo } from './hero-logo';
import { startPresence } from './presence';
import { bindThemeButtons } from './theme';
import { enhancePasswordFields } from './password-toggle';
import { enhanceFileInputs, watchFileInputs } from './file-inputs';
import { enhanceScrollRows } from './scroll-row';
import { keepTabOnSubmit } from './keep-tab';
import { locationPicker, propertyLocation, propertyMap } from './property-map';
import { comboField } from './combo-field';
import { authOverlay } from './auth-overlay';
import { stepCards } from './step-cards';
import { planEditor } from './plan-editor';
import { startInstalments } from './instalments';

window.Alpine = Alpine;

Alpine.data('markdownEditor', markdownEditor);
Alpine.data('stylingEditor', stylingEditor);
Alpine.data('heroEditor', heroEditor);
Alpine.data('footerEditor', footerEditor);
Alpine.data('propertyMap', propertyMap);
Alpine.data('propertyLocation', propertyLocation);
Alpine.data('locationPicker', locationPicker);
Alpine.data('comboField', comboField);
Alpine.data('authOverlay', authOverlay);
Alpine.data('stepCards', stepCards);
Alpine.data('planEditor', planEditor);

Alpine.start();
bindThemeButtons();
enhancePasswordFields();
enhanceFileInputs();
watchFileInputs();
enhanceScrollRows();
keepTabOnSubmit();
startPresence();
startMotion();
startHomepage();
startHero();
startFooterSeal();
startFloatingActions();
startPageLoader();
startInstalments();
void startHeroLogo();
