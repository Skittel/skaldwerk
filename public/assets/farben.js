// Farben erkennen, umrechnen und schreiben (Editor-Modernisierung, 20.12.2026). Gemeinsame Grundlage für die
// Farbfelder im Editor und die Farbanalyse der Projektsuche: window.swFarben.
// Erkannt werden #rgb, #rgba, #rrggbb, #rrggbbaa, rgb()/rgba() (Komma- und Leerzeichen-Schreibweise), hsl()/hsla(),
// benannte CSS-Farben und transparent. Nur in Farbkontexten: CSS-Werte, style-Attribute, <style>-Blöcke, SVG-Attribute.
(function () {
  'use strict';
  var NAMEN = {aliceblue:'f0f8ff',antiquewhite:'faebd7',aqua:'00ffff',aquamarine:'7fffd4',azure:'f0ffff',beige:'f5f5dc',bisque:'ffe4c4',black:'000000',blanchedalmond:'ffebcd',blue:'0000ff',blueviolet:'8a2be2',brown:'a52a2a',burlywood:'deb887',cadetblue:'5f9ea0',chartreuse:'7fff00',chocolate:'d2691e',coral:'ff7f50',cornflowerblue:'6495ed',cornsilk:'fff8dc',crimson:'dc143c',cyan:'00ffff',darkblue:'00008b',darkcyan:'008b8b',darkgoldenrod:'b8860b',darkgray:'a9a9a9',darkgreen:'006400',darkgrey:'a9a9a9',darkkhaki:'bdb76b',darkmagenta:'8b008b',darkolivegreen:'556b2f',darkorange:'ff8c00',darkorchid:'9932cc',darkred:'8b0000',darksalmon:'e9967a',darkseagreen:'8fbc8f',darkslateblue:'483d8b',darkslategray:'2f4f4f',darkslategrey:'2f4f4f',darkturquoise:'00ced1',darkviolet:'9400d3',deeppink:'ff1493',deepskyblue:'00bfff',dimgray:'696969',dimgrey:'696969',dodgerblue:'1e90ff',firebrick:'b22222',floralwhite:'fffaf0',forestgreen:'228b22',fuchsia:'ff00ff',gainsboro:'dcdcdc',ghostwhite:'f8f8ff',gold:'ffd700',goldenrod:'daa520',gray:'808080',green:'008000',greenyellow:'adff2f',grey:'808080',honeydew:'f0fff0',hotpink:'ff69b4',indianred:'cd5c5c',indigo:'4b0082',ivory:'fffff0',khaki:'f0e68c',lavender:'e6e6fa',lavenderblush:'fff0f5',lawngreen:'7cfc00',lemonchiffon:'fffacd',lightblue:'add8e6',lightcoral:'f08080',lightcyan:'e0ffff',lightgoldenrodyellow:'fafad2',lightgray:'d3d3d3',lightgreen:'90ee90',lightgrey:'d3d3d3',lightpink:'ffb6c1',lightsalmon:'ffa07a',lightseagreen:'20b2aa',lightskyblue:'87cefa',lightslategray:'778899',lightslategrey:'778899',lightsteelblue:'b0c4de',lightyellow:'ffffe0',lime:'00ff00',limegreen:'32cd32',linen:'faf0e6',magenta:'ff00ff',maroon:'800000',mediumaquamarine:'66cdaa',mediumblue:'0000cd',mediumorchid:'ba55d3',mediumpurple:'9370db',mediumseagreen:'3cb371',mediumslateblue:'7b68ee',mediumspringgreen:'00fa9a',mediumturquoise:'48d1cc',mediumvioletred:'c71585',midnightblue:'191970',mintcream:'f5fffa',mistyrose:'ffe4e1',moccasin:'ffe4b5',navajowhite:'ffdead',navy:'000080',oldlace:'fdf5e6',olive:'808000',olivedrab:'6b8e23',orange:'ffa500',orangered:'ff4500',orchid:'da70d6',palegoldenrod:'eee8aa',palegreen:'98fb98',paleturquoise:'afeeee',palevioletred:'db7093',papayawhip:'ffefd5',peachpuff:'ffdab9',peru:'cd853f',pink:'ffc0cb',plum:'dda0dd',powderblue:'b0e0e6',purple:'800080',rebeccapurple:'663399',red:'ff0000',rosybrown:'bc8f8f',royalblue:'4169e1',saddlebrown:'8b4513',salmon:'fa8072',sandybrown:'f4a460',seagreen:'2e8b57',seashell:'fff5ee',sienna:'a0522d',silver:'c0c0c0',skyblue:'87ceeb',slateblue:'6a5acd',slategray:'708090',slategrey:'708090',snow:'fffafa',springgreen:'00ff7f',steelblue:'4682b4',tan:'d2b48c',teal:'008080',thistle:'d8bfd8',tomato:'ff6347',turquoise:'40e0d0',violet:'ee82ee',wheat:'f5deb3',white:'ffffff',whitesmoke:'f5f5f5',yellow:'ffff00',yellowgreen:'9acd32'};
  var NAMEN_RE = new RegExp('\\b(' + Object.keys(NAMEN).join('|') + '|transparent)\\b', 'gi');
  var HEX_RE = /#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b/gi;
  var FUNK_RE = /\b(rgba?|hsla?)\(\s*([^()]*?)\s*\)/gi;

  function klemm(x, lo, hi) { return Math.min(hi, Math.max(lo, x)); }
  function hexTeil(n) { var h = Math.round(klemm(n, 0, 255)).toString(16); return h.length < 2 ? '0' + h : h; }

  // "#abc" | "#aabbccdd" | "rgb(…)" | "hsl(…)" | Name → {r,g,b,a,art} oder null
  function parse(roh) {
    var s = String(roh || '').trim(), m;
    if (s.charAt(0) === '#') {
      var h = s.slice(1);
      if (!/^[0-9a-f]+$/i.test(h) || [3, 4, 6, 8].indexOf(h.length) < 0) return null;
      if (h.length <= 4) h = h.split('').map(function (c) { return c + c; }).join('');
      return {r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16), a: h.length === 8 ? parseInt(h.slice(6, 8), 16) / 255 : 1, art: 'hex'};
    }
    if ((m = /^(rgba?|hsla?)\(\s*(.*?)\s*\)$/i.exec(s))) {
      var f = m[1].toLowerCase(), teile = m[2].split(/\s*[,\/]\s*|\s+/).filter(Boolean), a = 1;
      if (teile.length < 3) return null;
      if (teile.length >= 4) { var at = teile[3]; a = at.slice(-1) === '%' ? parseFloat(at) / 100 : parseFloat(at); if (isNaN(a)) return null; }
      if (f.slice(0, 3) === 'rgb') {
        var kan = teile.slice(0, 3).map(function (t) { return t.slice(-1) === '%' ? parseFloat(t) * 2.55 : parseFloat(t); });
        if (kan.some(isNaN)) return null;
        return {r: klemm(kan[0], 0, 255), g: klemm(kan[1], 0, 255), b: klemm(kan[2], 0, 255), a: klemm(a, 0, 1), art: 'rgb'};
      }
      var hh = parseFloat(teile[0]), ss = parseFloat(teile[1]) / 100, ll = parseFloat(teile[2]) / 100;
      if ([hh, ss, ll].some(isNaN)) return null;
      var rgb = hslZuRgb(((hh % 360) + 360) % 360, klemm(ss, 0, 1), klemm(ll, 0, 1));
      return {r: rgb[0], g: rgb[1], b: rgb[2], a: klemm(a, 0, 1), art: 'hsl'};
    }
    var n = s.toLowerCase();
    if (n === 'transparent') return {r: 0, g: 0, b: 0, a: 0, art: 'name'};
    if (NAMEN[n]) { var p = parse('#' + NAMEN[n]); p.art = 'name'; return p; }
    return null;
  }
  function hslZuRgb(h, s, l) {
    var c = (1 - Math.abs(2 * l - 1)) * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = l - c / 2, r, g, b;
    if (h < 60) { r = c; g = x; b = 0; } else if (h < 120) { r = x; g = c; b = 0; } else if (h < 180) { r = 0; g = c; b = x; } else if (h < 240) { r = 0; g = x; b = c; } else if (h < 300) { r = x; g = 0; b = c; } else { r = c; g = 0; b = x; }
    return [(r + m) * 255, (g + m) * 255, (b + m) * 255];
  }
  function rgbZuHsl(r, g, b) {
    r /= 255; g /= 255; b /= 255;
    var max = Math.max(r, g, b), min = Math.min(r, g, b), h = 0, s = 0, l = (max + min) / 2, d = max - min;
    if (d !== 0) {
      s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
      if (max === r) h = ((g - b) / d + (g < b ? 6 : 0)); else if (max === g) h = (b - r) / d + 2; else h = (r - g) / d + 4;
      h *= 60;
    }
    return [h, s * 100, l * 100];
  }
  // Normalisierte Schreibweise: #rrggbb bzw. #rrggbbaa (Kleinbuchstaben)
  function hex(c, mitAlpha) { var h = '#' + hexTeil(c.r) + hexTeil(c.g) + hexTeil(c.b); if (c.a < 1 || mitAlpha) h += hexTeil(c.a * 255); return h; }
  function rund(x, n) { var f = Math.pow(10, n || 0); return Math.round(x * f) / f; }
  // In der Schreibweise des Originals ausgeben (Name wird zu Hex, weil nicht jede Farbe einen Namen hat)
  function schreiben(c, art, vorbild) {
    art = art || c.art || 'hex';
    var alpha = c.a < 1;
    if (art === 'rgb') {
      var kommas = !vorbild || vorbild.indexOf(',') >= 0, r = Math.round(c.r), g = Math.round(c.g), b = Math.round(c.b);
      if (kommas) return (alpha ? 'rgba(' : 'rgb(') + r + ', ' + g + ', ' + b + (alpha ? ', ' + rund(c.a, 3) : '') + ')';
      return 'rgb(' + r + ' ' + g + ' ' + b + (alpha ? ' / ' + rund(c.a, 3) : '') + ')';
    }
    if (art === 'hsl') {
      var hsl = rgbZuHsl(c.r, c.g, c.b), kommasH = !vorbild || vorbild.indexOf(',') >= 0;
      if (kommasH) return (alpha ? 'hsla(' : 'hsl(') + Math.round(hsl[0]) + ', ' + Math.round(hsl[1]) + '%, ' + Math.round(hsl[2]) + '%' + (alpha ? ', ' + rund(c.a, 3) : '') + ')';
      return 'hsl(' + Math.round(hsl[0]) + ' ' + Math.round(hsl[1]) + '% ' + Math.round(hsl[2]) + '%' + (alpha ? ' / ' + rund(c.a, 3) : '') + ')';
    }
    var h = hex(c);
    // Kurzform behalten, wenn das Vorbild kurz war und sie möglich ist
    if (vorbild && vorbild.length <= 5 && /^#(.)\1(.)\2(.)\3(?:(.)\4)?$/i.test(h.replace(/^#(.)(.)(.)(.)(.)(.)(?:(.)(.))?$/, function (_, a, b2, cc, d, e, f, g2, hh) { return '#' + a + b2 + cc + d + e + f + (g2 ? g2 + hh : ''); }))) {
      var k = '#' + h.charAt(1) + h.charAt(3) + h.charAt(5) + (h.length === 9 ? h.charAt(7) : '');
      if (parse(k) && hex(parse(k)) === h) return k;
    }
    return h;
  }
  // Helligkeit (0 dunkel … 1 hell) für Rahmen um helle Farbfelder
  function hell(c) { return (0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b) / 255; }
  // Abstand zweier Farben (0 … ~441), grob nach RGB – für „ähnliche Farben“ als Vorschlag
  function abstand(a, b) { return Math.sqrt(Math.pow(a.r - b.r, 2) + Math.pow(a.g - b.g, 2) + Math.pow(a.b - b.b, 2)); }

  // Bereiche eines Textes, in denen Farben erwartet werden: [von, bis) als Zeichenindizes.
  // css: ganzer Text. html/svg: <style>…</style>, style="…", Farbattribute (fill, stroke, stop-color, color, flood-color, lighting-color).
  // Andere Sprachen: keine (zu viele Fehltreffer).
  function kontexte(text, sprache) {
    if (sprache === 'css') return [[0, text.length]];
    if (sprache !== 'html' && sprache !== 'svg' && sprache !== 'xml') return [];
    var b = [], m, re1 = /<style\b[^>]*>([\s\S]*?)<\/style>/gi, re2 = /\bstyle\s*=\s*("([^"]*)"|'([^']*)')/gi, re3 = /\b(fill|stroke|stop-color|flood-color|lighting-color|color)\s*=\s*("([^"]*)"|'([^']*)')/gi;
    while ((m = re1.exec(text))) b.push([m.index + m[0].indexOf(m[1]), m.index + m[0].indexOf(m[1]) + m[1].length]);
    while ((m = re2.exec(text))) b.push([m.index + m[0].length - (m[2] !== undefined ? m[2] : m[3]).length - 1, m.index + m[0].length - 1]);
    while ((m = re3.exec(text))) b.push([m.index + m[0].length - (m[3] !== undefined ? m[3] : m[4]).length - 1, m.index + m[0].length - 1]);
    return b;
  }
  // Kommentare in CSS ausnehmen (Farben in Kommentaren zählen nicht)
  function kommentare(text, sprache) {
    var k = [], m, re = sprache === 'css' ? /\/\*[\s\S]*?\*\//g : /<!--[\s\S]*?-->/g;
    while ((m = re.exec(text))) k.push([m.index, m.index + m[0].length]);
    return k;
  }
  function inBereich(bereiche, i) { for (var j = 0; j < bereiche.length; j++) if (i >= bereiche[j][0] && i < bereiche[j][1]) return true; return false; }

  // Alle Farben eines Textes: [{von, bis, roh, farbe, hex, art}], aufsteigend nach Position
  function finden(text, sprache) {
    var treffer = [], ctx = kontexte(text, sprache), kom = kommentare(text, sprache), m;
    if (!ctx.length) return treffer;
    var ok = function (i) { return inBereich(ctx, i) && !inBereich(kom, i); };
    var push = function (von, roh, art) {
      var f = parse(roh); if (!f) return;
      treffer.push({von: von, bis: von + roh.length, roh: roh, farbe: f, hex: hex(f), art: art});
    };
    HEX_RE.lastIndex = 0;
    while ((m = HEX_RE.exec(text))) {
      var vor = text.charAt(m.index - 1);
      // Kein Farbwert: Teil eines Namens/IDs (url(#id), href="#a"), oder direkt an einem Wortzeichen
      if (!ok(m.index) || /[\w-]/.test(vor) || /[\w-]/.test(text.charAt(m.index + m[0].length))) continue;
      var davor = text.slice(Math.max(0, m.index - 6), m.index);
      if (/url\(\s*["']?$/i.test(davor) || /href=["']$/i.test(davor)) continue;
      push(m.index, m[0], 'hex');
    }
    FUNK_RE.lastIndex = 0;
    while ((m = FUNK_RE.exec(text))) { if (ok(m.index)) push(m.index, m[0], m[1].toLowerCase().slice(0, 3)); }
    NAMEN_RE.lastIndex = 0;
    while ((m = NAMEN_RE.exec(text))) {
      if (!ok(m.index)) continue;
      var v = text.charAt(m.index - 1), n = text.charAt(m.index + m[0].length);
      // Nur als Wert: nach ":" / Leerzeichen / "(" / "," und vor ";" / Leerzeichen / ")" / "," / Anführungszeichen / Ende
      if (!/[:\s(,"']/.test(v || ' ') || !/[;\s),"'}!]/.test(n || ' ')) continue;
      if (/[\w-]/.test(v) || /[\w-]/.test(n)) continue;
      // Kein Eigenschaftsname (z. B. "color:" selbst) und kein Teil von Bezeichnern wie --gray-1
      if (text.charAt(m.index + m[0].length) === ':' ) continue;
      push(m.index, m[0], 'name');
    }
    treffer.sort(function (a, b) { return a.von - b.von; });
    // Überschneidungen (Name innerhalb einer Funktion o. Ä.) entfernen
    var erg = [], ende = -1;
    treffer.forEach(function (t) { if (t.von >= ende) { erg.push(t); ende = t.bis; } });
    return erg;
  }

  window.swFarben = {parse: parse, hex: hex, schreiben: schreiben, hell: hell, abstand: abstand, finden: finden, kontexte: kontexte, rgbZuHsl: rgbZuHsl, hslZuRgb: hslZuRgb, NAMEN: NAMEN};
})();
