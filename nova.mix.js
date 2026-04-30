const mix  = require('laravel-mix')
const path = require('path')

class NovaAiReportExtension {
    name() {
        return 'nova-ai-report'
    }

    register(packageName) {
        this.packageName = packageName
    }

    webpackConfig(webpackConfig) {
        webpackConfig.externals = {
            vue: 'Vue',
        }

        webpackConfig.resolve = webpackConfig.resolve || {}
        webpackConfig.resolve.alias = {
            ...(webpackConfig.resolve.alias || {}),
            'laravel-nova': path.join(
                __dirname,
                '../../../vendor/laravel/nova/resources/js/mixins/packages.js'
            ),
        }

        webpackConfig.output = {
            ...(webpackConfig.output || {}),
            uniqueName: this.packageName || 'concept24/nova-ai-report',
        }
    }
}

mix.extend('nova', new NovaAiReportExtension())
