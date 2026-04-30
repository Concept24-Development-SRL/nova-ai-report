const mix = require('laravel-mix')

require('./nova.mix')

mix
    .setPublicPath('dist')
    .js('resources/js/tool.js', 'js/nova-ai-report.js')
    .vue({ version: 3 })
    .css('resources/css/tool.css', 'css/nova-ai-report.css')
    .nova('concept24/nova-ai-report')
    .webpackConfig({
        // Disable code splitting — Nova serves assets as a single file via
        // /nova-api/scripts/{name}, so dynamic chunks are unreachable at runtime.
        optimization: {
            splitChunks: false,
            runtimeChunk: false,
        },
    })
