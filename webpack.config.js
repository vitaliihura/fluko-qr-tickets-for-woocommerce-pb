/**
 * The wp-scripts defaults with these changes: entries live in assets/src and
 * the bundles land in assets/dist; the scanner gets the ZXing reader as a
 * chunk of its own, its wasm file next to it and no CDN address inside.
 */
const path = require('path');
const CopyPlugin = require('copy-webpack-plugin');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const WooCommerceDependencyExtractionWebpackPlugin = require('@woocommerce/dependency-extraction-webpack-plugin');

module.exports = {
    ...defaultConfig,
    entry: {
        'fluko-admin-ui': './assets/src/fluko-admin-ui.js',
        admin: './assets/src/admin.js',
        product: './assets/src/product.js',
        order: './assets/src/order.js',
        ticket: './assets/src/ticket.js',
        customer: './assets/src/customer.js',
        scanner: './assets/src/scanner.js',
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'assets/dist'),
    },
    module: {
        ...defaultConfig.module,
        rules: [
            ...defaultConfig.module.rules,
            {
                test: /node_modules[\\/](barcode-detector|zxing-wasm)[\\/].+\.js$/,
                loader: path.resolve(__dirname, 'tools/strip-cdn-loader.js'),
            },
        ],
    },
    // WooCommerce packages come from the shop, not from the bundle.
    plugins: [
        ...defaultConfig.plugins.filter(
            (plugin) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
        ),
        new WooCommerceDependencyExtractionWebpackPlugin(),
        new CopyPlugin({
            patterns: [
                {
                    from: 'node_modules/zxing-wasm/dist/reader/zxing_reader.wasm',
                    to: 'zxing_reader.wasm',
                },
            ],
        }),
    ],
};
