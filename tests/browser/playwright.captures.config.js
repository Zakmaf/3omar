// @ts-check
const { defineConfig } = require('@playwright/test');
const config = require('./playwright.config');

module.exports = defineConfig(config, { testDir: `${__dirname}/captures` });
