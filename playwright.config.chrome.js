const config = require('./playwright.config.js');

module.exports = {
  ...config,
  testMatch: '**/chrome.spec.js',
  projects: config.projects.filter((project) => project.name === 'chromium'),
};
