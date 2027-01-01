import assert from 'node:assert/strict';
import { test } from 'node:test';
import { articleHtml } from '../src/modules/site/article-html';

test('the text of an article keeps its shape and loses what runs', () => {
  for (const [given, kept] of [
    ['<h1>عنوان</h1><p class="a" style=\'x\'>نص <b>مهم</b><br /></p>', '<h1>عنوان</h1><p class="a" style=\'x\'>نص <b>مهم</b><br /></p>'],
    ['<script>alert(1)</script><p>نص</p><iframe src="x"></iframe><img src=x onerror=alert(1)>', 'alert(1)<p>نص</p>'],
    ['<a href="https://x.com/?a=1&b=2" target="_blank" onclick="go()">رابط</a>', '<a href="https://x.com/?a=1&b=2" target="_blank">رابط</a>'],
    ['<a href="javascript:alert(1)">x</a><a href=" java&#115;cript:alert(1)">y</a><a href=\'JaVa\tscript&colon;a\'>z</a>', '<a>x</a><a>y</a><a>z</a>'],
    ['5 < 6 و <b>7</b> > 6', '5 < 6 و <b>7</b> > 6'], ['a<!-- <b>x</b> -->b<?php echo 1 ?>c', 'abc'], ['<p/onclick=alert(1)>x</p>', '<p>x</p>'], ['<P ONCLICK=a>x</P>', '<P>x</P>'], ['نص <b غير مقفول', 'نص <b غير مقفول>'],
    ['<<script>b>x', 'b>x'],
  ] as const) assert.equal(articleHtml(given), kept);
});
