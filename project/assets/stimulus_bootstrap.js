import { startStimulusApp } from '@symfony/stimulus-bundle';

// Exported so entry points can register controllers that live outside assets/controllers (bundles).
export const app = startStimulusApp();
