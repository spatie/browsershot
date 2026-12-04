// Runs bin/browser.cjs with a stub Puppeteer and returns every value of the
// requested environment variable, matched case-insensitively, from the
// options passed to puppeteer.launch()
const { callChrome } = require('../../bin/browser.cjs');

const request = JSON.parse(process.argv[2]);

callChrome({
    launch: async (launchOptions) => {
        const name = request.options.envName.toLowerCase();
        const values = Object.keys(launchOptions.env)
            .filter(key => key.toLowerCase() === name)
            .map(key => launchOptions.env[key]);

        console.log(JSON.stringify({ result: values.join(',') }));
        process.exit(0);
    },
});
