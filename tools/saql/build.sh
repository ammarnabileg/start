#!/bin/sh
# يبني assets/home-3d-scene.js من حدود assets/arab-map-data.js
set -e; cd "$(dirname "$0")"; T=$(mktemp -d)
node -e "global.window={};require('../../assets/arab-map-data.js');const D=window.ARABMAP;D.p.forEach((p,i)=>console.log(D.k[i],p.join(' ')))" > "$T/c.txt"
${CXX:-g++} -std=c++17 -O2 product.cpp -o "$T/p"; "$T/p" < "$T/c.txt" > ../../assets/home-3d-scene.js; node --check ../../assets/home-3d-scene.js; rm -r "$T"; wc -c ../../assets/home-3d-scene.js
