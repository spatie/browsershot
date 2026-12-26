// Stands in for bin/browser.cjs: returns the modes of the directories with the options and the html
const fs = require('fs');
const path = require('path');

const optionsPath = new URL(process.argv[2].substring(3));
const options = JSON.parse(fs.readFileSync(optionsPath));

const modes = [optionsPath, new URL(options.url)]
    .map(url => (fs.statSync(path.dirname(url.pathname)).mode & 0o777).toString(8));

console.log(JSON.stringify({ result: modes.join(' ') }));
