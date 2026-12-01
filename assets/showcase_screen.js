import { Application } from '@hotwired/stimulus';
import DisplayController from './controllers/display_controller.js';
import ShowcaseScreenController from './controllers/showcase_screen_controller.js';

const application = Application.start();
application.register('display', DisplayController);
application.register('showcase-screen', ShowcaseScreenController);
