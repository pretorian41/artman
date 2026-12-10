// Entry point for EasyAdmin (DashboardController::configureAssets()).
import { app } from './stimulus_bootstrap.js';
import RichTextController from '@artman/content-pages/rich_text_controller.js';
import './styles/admin.css';

// TipTap editor of content pages (artman/content-pages-bundle): about, contacts, home.
app.register('rich-text', RichTextController);
