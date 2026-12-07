const { spawnSync } = require('child_process');
const { callChrome } = require('../../bin/browser.cjs');

const request = JSON.parse(process.argv[2]);

callChrome({
    launch: async (launchOptions) => {
        const child = spawnSync(process.execPath, [
            '-e',
            'console.log(JSON.stringify({ result: process.env[process.argv[1]] ?? "" }))',
            request.options.envName,
        ], { env: launchOptions.env, stdio: 'inherit' });

        process.exit(child.status ?? 1);
    },
});
