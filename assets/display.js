import { Application } from '@hotwired/stimulus';
import DisplayController from './controllers/display_controller.js';
import PairingController from './controllers/pairing_controller.js';

const application = Application.start();
application.register('display', DisplayController);
application.register('pairing', PairingController);
