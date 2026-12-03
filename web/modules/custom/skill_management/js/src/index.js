import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './App';

const rootEl = document.getElementById('skill-selector-root');
if (rootEl) {
  createRoot(rootEl).render(<App />);
}
