// Stands in for bin/browser.cjs: returns the value of the requested environment variable
const options = JSON.parse(process.argv[2]);

console.log(JSON.stringify({ result: String(process.env[options.options.envName] ?? '') }));
