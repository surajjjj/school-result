#!/bin/sh
# UI badalne ke baad: npm i react react-dom react-icons esbuild  phir  sh build.sh
esbuild=${ESBUILD:-npx esbuild}
$esbuild ui/main.jsx --bundle --minify --target=es2021 --jsx=automatic --define:process.env.NODE_ENV='"production"' --outfile=public/assets/app.js
