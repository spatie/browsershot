// Runs bin/browser.cjs with a stub Puppeteer and returns the requested
// environment variable from the options passed to puppeteer.launch()
const { callChrome } = require('../../bin/browser.cjs');

const request = JSON.parse(process.argv[2]);

callChrome({
    launch: async (launchOptions) => {
        console.log(JSON.stringify({ result: String(launchOptions.env[request.options.envName] ?? '') }));
        process.exit(0);
    },
});
