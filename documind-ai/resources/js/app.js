
import { createApp } from 'vue';
import App from './App.vue';

// Design system
import '../css/designSystem.css';

// Core styles
import '../css/app.css';
import '../css/workspaceOverview.css';
import '../css/members.css';
import '../css/settings.css';
import '../css/profilePhoto.css';
import '../css/workspaceSettings.css';

// Theme
import '../css/theme.css';

// Document management
import '../css/advancedDocuments.css';
import '../css/documentModals.css';
import '../css/documentManagement.css';

// Advanced AI
import '../css/advancedAi.css';
import '../css/shellPolish.css';
import '../css/overviewPolish.css';
import '../css/documentsPolish.css';
import '../css/aiPolish.css';
import '../css/finalPolish.css';
import '../css/responsive.css';

// Official logo + feedback (additive, loaded last)
import '../css/branding.css';
import '../css/feedback.css';
import '../css/feedbackAdmin.css';

createApp(App).mount('#app');
