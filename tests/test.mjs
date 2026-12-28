// OPReplace: what it finds, what it changes and never changes, the way back, accidents, and who can use it.
import { Browser, check, finish, form, php as run, settingsPages, suite, uninstall, url, wp } from './lib.mjs';
import { deep } from './deep.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-replace';
const POST = '/wp-admin/admin-post.php';
const b64 = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'),true)`;
const php = (code) => run(`\\OpenPlug\\Replace\\load_admin();$R='\\OpenPlug\\Replace'.chr(92);global $wpdb;$p=$wpdb->prefix;${code}`);
const all = `for($i=0;$i<900&&call_user_func($R.'job');$i++)call_user_func($R.'step',5);`;
const ask = (more) => ({ find: '', replace: '', capitals: 1, words: 0, regex: 0, places: ['content', 'fields', 'categories', 'settings'], ...more });
/** Looks and replaces, as the page does. Gives the run. */
const change = (more, between = '') => php(`$id=call_user_func($R.'start_search',${b64(ask(more))});if(is_wp_error($id))return array('error'=>$id->get_error_message());${all}$found=call_user_func($R.'runs')[$id];${between}$go=call_user_func($R.'start_replace',$id);${all}return array('id'=>$id,'found'=>$found,'go'=>is_wp_error($go)?$go->get_error_message():$go,'run'=>call_user_func($R.'runs')[$id],'notes'=>$wpdb->get_col("SELECT note FROM {$p}openplug_replace_rows WHERE note<>''"));`);
const undo = (id) => php(`$g=call_user_func($R.'start_undo','${id}');${all}return array(is_wp_error($g)?$g->get_error_message():$g,call_user_func($R.'runs')['${id}']);`);

const admin = new Browser();
await admin.login();
run(`update_option('openplug_replace',array('keep'=>'30','_setup'=>'done'));return 1;`);
await settingsPages(admin, PAGE, 'openplug_replace');
await suite(admin, 'openplug-replace', { old: 'tools.php' });

// Everything the database holds, but for what is ours or changes by itself.
// recovery_keys: WordPress writes it once a day by itself.
const sums = () => php(`$r=array();foreach($wpdb->get_col('SHOW TABLES') as $t)if(!preg_match('/options|usermeta|openplug/',$t))$r[$t]=$wpdb->get_row("CHECKSUM TABLE \`$t\`",ARRAY_N)[1];foreach($wpdb->get_results("SELECT option_name n,option_value v FROM $wpdb->options WHERE option_name NOT LIKE '%transient%' AND option_name NOT LIKE '%openplug%' AND option_name NOT IN ('cron','rewrite_rules','_wp_suggested_policy_text_has_changed','recovery_keys')") as $o)$r[$o->n]=md5($o->v);return $r;`);
const different = (a, b) => [...new Set([...Object.keys(a), ...Object.keys(b)])].filter((k) => a[k] !== b[k]);

// Values of every kind, written to the database as they are.
const old = 'https://old-shop.test/a';
const now = 'https://new.test/longer/address';
const class_ = `O:8:"stdClass":2:{s:3:"url";s:${old.length}:"${old}";s:1:"n";i:5;}`;
const inner = JSON.stringify({ [old]: old, n: 1.5, e: 'è 🙂', deep: [{ u: `${old}?x=1&y=2` }] });
const values = {
  text: `Go to ${old} — è 🙂 ${old}`,
  list: null,
  object: class_,
  own: `C:11:"ArrayObject":${`x:i:0;a:1:{i:0;s:${old.length}:"${old}";};m:a:0:{}`.length}:{x:i:0;a:1:{i:0;s:${old.length}:"${old}";};m:a:0:{}}`,
  damaged: `a:1:{s:1:"u";s:99:"${old}";}`,
  json: inner,
  slashes: inner.replaceAll('/', '\\/'),
  number: '12345678901234567890',
};
const post = php(`$v=${b64(values)};$v['list']=serialize(array('${old}'=>'${old}','in'=>serialize(array('u'=>'${old}','t'=>true,'f'=>0.1)),'json'=>$v['json'],'e'=>'è 🙂 ${old}'));
  $c='<!-- wp:cover {"url":"${old}","note":"a \\u0026 b \\u002d\\u002d c","n":1.0} --><p>See <a href="${old}?a=1&amp;b=2">it</a></p><!-- /wp:cover -->';
  $wpdb->insert($wpdb->posts,array('post_title'=>'Old Shop','post_name'=>'old-shop-page','post_content'=>$c,'post_status'=>'publish','post_type'=>'page','guid'=>'${old}','post_excerpt'=>'','to_ping'=>'','pinged'=>'','post_content_filtered'=>''));$id=$wpdb->insert_id;
  foreach($v as $k=>$x)$wpdb->insert($wpdb->postmeta,array('post_id'=>$id,'meta_key'=>"opr_$k",'meta_value'=>$x));
  $wpdb->insert($wpdb->postmeta,array('post_id'=>$id,'meta_key'=>'_wp_attached_file','meta_value'=>'${old}'));
  update_option('opr_setting',array('u'=>'${old}'));return $id;`);
const metas = () => php(`$r=array();foreach($wpdb->get_results("SELECT meta_key k,meta_value v FROM $wpdb->postmeta WHERE post_id=${post}") as $m)$r[$m->k]=$m->v;return $r;`);
const content = () => php(`return $wpdb->get_var("SELECT post_content FROM $wpdb->posts WHERE ID=${post}");`);
const first = sums();
const before = metas();

const looked = php(`$id=call_user_func($R.'start_search',${b64(ask({ find: old, replace: now }))});${all}return call_user_func($R.'runs')[$id];`);
check('looking changes nothing', looked.state === 'found' && looked.spots > 7 && !different(first, sums()).length, JSON.stringify([looked, different(first, sums())]));
const one = change({ find: old, replace: now });
const after = metas();
check('replaced', one.run?.state === 'done' && one.run.changed > 6, JSON.stringify(one));
check('a text', after.opr_text === `Go to ${now} — è 🙂 ${now}`, after.opr_text);
const lists = php(`$l=unserialize($wpdb->get_var("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=${post} AND meta_key='opr_list'"));$in=unserialize($l['in']);$o=unserialize($wpdb->get_var("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=${post} AND meta_key='opr_object'"));return array(array_keys($l),$l['${old}'],$in,$l['json'],$l['e'],$o->url,$o->n,get_option('opr_setting'));`);
check('lists of PHP, one in the other, names of fields untouched', lists[0][0] === old && lists[1] === now && lists[2].u === now && lists[2].t === true && lists[2].f === 0.1 && JSON.parse(lists[3])[old] === now && lists[4] === `è 🙂 ${now}`, JSON.stringify(lists));
check('objects keep their class', after.opr_object.startsWith('O:8:"stdClass":2:') && lists[5] === now && lists[6] === 5, after.opr_object);
check('settings', lists[7].u === now, JSON.stringify(lists[7]));
check('JSON, the rest as it was written', after.opr_json === inner.replace(`:"${old}"`, `:"${now}"`).replace(`"u":"${old}`, `"u":"${now}`), after.opr_json);
check('JSON with slashes', after.opr_slashes.includes(now.replaceAll('/', '\\/')) && JSON.parse(after.opr_slashes).deep[0].u === `${now}?x=1&y=2`, after.opr_slashes);
check('blocks, their signs and numbers as they were', content() === `<!-- wp:cover {"url":"${now}","note":"a \\u0026 b \\u002d\\u002d c","n":1.0} --><p>See <a href="${now}?a=1&amp;b=2">it</a></p><!-- /wp:cover -->`, content());
check('a damaged list and one written by a class are left alone', after.opr_damaged === before.opr_damaged && after.opr_own === before.opr_own && one.notes.some((n) => /already damaged/.test(n)) && one.notes.some((n) => /in its own way/.test(n)), JSON.stringify(one.notes));
check('files, addresses of pages and identifiers are not touched', after._wp_attached_file === old && php(`$q=get_post(${post});return $q->guid.$q->post_name;`) === `${old}old-shop-page`);
const back = undo(one.id);
check('undo puts everything back, byte by byte', back[0] === true && back[1].state === 'undone' && !different(first, sums()).length && JSON.stringify(before) === JSON.stringify(metas()), JSON.stringify([back, different(first, sums())]));
check('undo twice changes nothing', /nothing to undo/.test(undo(one.id)[0]));

// The address of the site.
const home = change({ find: url, replace: 'https://elsewhere.test' });
const kept = php(`wp_cache_flush();return array($wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='siteurl'"),$wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='home'"));`);
check('the address of the site stays, and the dashboard opens', kept.join() === `${url},${url}` && (await admin.open(PAGE)).status === 200, JSON.stringify([kept, home.run]));
undo(home.id);
check('and that too goes back', !different(first, sums()).length, different(first, sums()));

// Ways of asking.
const swap = (more, value) => php(`$s=new \\OpenPlug\\Replace\\Swapper(${b64(ask(more))});try{return $s->swap(base64_decode('${Buffer.from(value).toString('base64')}'));}catch(\\OpenPlug\\Replace\\Unsafe $e){return 'unsafe';}`);
check('whole words', swap({ find: 'art', replace: 'craft', words: 1 }, 'art party àrt art-school') === 'craft party àrt craft-school');
check('capitals', swap({ find: 'èra', replace: 'x', capitals: 0 }, 'ÈRA èra') === 'x x' && swap({ find: 'èra', replace: 'x' }, 'ÈRA èra') === 'ÈRA x');
check('dollars and backslashes are only texts', swap({ find: 'price', replace: '$1 \\1 ${0}' }, 'price') === '$1 \\1 ${0}');
check('expressions with groups', swap({ find: '(\\d+) euro', replace: '€$1', regex: 1 }, '15 euro') === '€15');
check('an expression with our own sign', swap({ find: 'a~b', replace: 'c', regex: 1 }, 'a~b') === 'c');
check('signs of HTML', swap({ find: 'Tom & Co', replace: 'A & B' }, 'Tom &amp; Co, Tom & Co') === 'A &amp; B, A & B');
const cover = `<!-- wp:cover {"url":"${url}/wp-content/uploads/cover/a.jpg","text":"my cover"} --><div class="wp-block-cover" title="cover"><cover>A cover, <a href="${url}/cover-page/">the cover</a> <a href="/cover/">or</a> https://other.test/cover</cover></div><!-- /wp:cover -->`;
check('a word is changed where people read it, not in tags, classes, files and links', swap({ find: 'cover', replace: 'lid' }, cover) === `<!-- wp:cover {"url":"${url}/wp-content/uploads/cover/a.jpg","text":"my lid"} --><div class="wp-block-cover" title="lid"><cover>A lid, <a href="${url}/cover-page/">the lid</a> <a href="/cover/">or</a> https://other.test/lid</cover></div><!-- /wp:cover -->`, swap({ find: 'cover', replace: 'lid' }, cover));
check('nor in names of attributes', swap({ find: 'title', replace: 'name' }, '<a title="title" class="x">title = title</a>') === '<a title="name" class="x">name = name</a>');
const styled = '<!-- wp:group {"className":"my-cover big","anchor":"cover","text":"cover"} --><div id="cover" class="wp-block-group my-cover big">A cover, <a href="#cover">cover</a> info@cover.test cover@site.test</div><!-- /wp:group --><style>.my-cover, #cover { color: red } </style>';
check('nor in classes, anchors, styles and email addresses, in the block and in its HTML alike', swap({ find: 'cover', replace: 'lid' }, styled) === styled.replace('"text":"cover"', '"text":"lid"').replace('A cover', 'A lid').replace('>cover</a>', '>lid</a>'), swap({ find: 'cover', replace: 'lid' }, styled));
check('who writes more than a word changes those too', swap({ find: 'info@cover.test', replace: 'hi@lid.test' }, styled).includes('hi@lid.test'));
check('nor in names of shortcodes', swap({ find: 'gallery', replace: 'photos' }, '[gallery ids="1"] our gallery [my gallery]') === '[gallery ids="1"] our photos [my photos]');
check('nor in the address of the site', swap({ find: 'openplug', replace: 'farm' }, `openplug <a href="${url}/a">${url}</a> https://openplug.test`) === `farm <a href="${url}/a">${url}</a> https://farm.test`);
check('who writes more than a word gets it everywhere', swap({ find: '<cover>', replace: '<b>' }, '<cover>x') === '<b>x' && swap({ find: '/cover-page/', replace: '/lid/' }, cover).includes(`href="${url}/lid/"`) && swap({ find: 'a.jpg', replace: 'b.jpg' }, cover).includes('/cover/b.jpg'));
check('broken characters are left', php(`$s=new \\OpenPlug\\Replace\\Swapper(${b64(ask({ find: 'old', replace: 'new' }))});try{return $s->swap("old \\xff");}catch(\\OpenPlug\\Replace\\Unsafe $e){return 'unsafe';}`) === 'unsafe');
const refused = (more) => change(more).error ?? '';
check('what can not be asked is refused', /two characters/.test(refused({ find: 'a', replace: 'b' })) && /same/.test(refused({ find: 'aa', replace: 'aa' })) && /mistake/.test(refused({ find: '(', replace: 'b', regex: 1 })) && /nothing at all/.test(refused({ find: 'x*', replace: 'b', regex: 1 })) && /at least one place/.test(refused({ find: 'aa', replace: 'b', places: ['no'] })));

// Tables of others: double key, no key, short columns, three-byte characters, no transactions, many rows.
php(`$wpdb->query("CREATE TABLE {$p}opr_two (a VARCHAR(20), b INT, t VARCHAR(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin, PRIMARY KEY (a,b)) ENGINE=InnoDB");$wpdb->query("CREATE TABLE {$p}opr_none (t TEXT)");$wpdb->query("CREATE TABLE {$p}opr_three (id INT PRIMARY KEY, t VARCHAR(90)) DEFAULT CHARSET=utf8mb3");$wpdb->query("CREATE TABLE {$p}opr_plain (id INT AUTO_INCREMENT PRIMARY KEY, t TEXT) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
  $v=array();for($i=0;$i<240;$i++)$v[]="('k".intdiv($i,3)."',$i,'zebra $i')";$wpdb->query("INSERT INTO {$p}opr_two VALUES ".implode(',',$v));$wpdb->query("INSERT INTO {$p}opr_none VALUES ('zebra')");$wpdb->query("INSERT INTO {$p}opr_three VALUES (1,'zebra')");
  $v=array();for($i=0;$i<30000;$i++)$v[]="('".(0===$i%100?'zebra':'horse')." $i')";$wpdb->query("INSERT INTO {$p}opr_plain (t) VALUES ".implode(',',$v));return 1;`);
const T = (n) => `table:${php('return $p;')}opr_${n}`;
const table = (n) => php(`return $wpdb->get_row("CHECKSUM TABLE {$p}opr_${n}",ARRAY_N)[1];`);
const start = ['two', 'three', 'plain'].map(table);
const many = change({ find: 'zebra', replace: 'lion', places: [T('two'), T('plain'), T('none')] });
check('every row once, with a double key and in a large table', many.run?.changed === 540 && php(`return array($wpdb->get_var("SELECT COUNT(*) FROM {$p}opr_two WHERE t LIKE 'lion %'"),$wpdb->get_var("SELECT COUNT(*) FROM {$p}opr_plain WHERE t LIKE 'lion %'"),$wpdb->get_var("SELECT t FROM {$p}opr_none"));`).join() === '240,300,zebra', JSON.stringify(many.run));
undo(many.id);
check('and back', ['two', 'three', 'plain'].map(table).join() === start.join());
const long = change({ find: 'zebra', replace: 'a very long animal', places: [T('two')] });
check('what does not fit is not cut', long.run?.changed === 0 && long.run.skipped === 240 && table('two') === start[0], JSON.stringify(long.run));
const emoji = change({ find: 'zebra', replace: '🦓', places: [T('three')] });
check('a table without emoji keeps its text', emoji.run?.changed === 0 && table('three') === start[1], JSON.stringify([emoji.run, emoji.notes]));

// The server dies just after a new text is written, in a table without transactions.
const run2 = php(`$id=call_user_func($R.'start_search',${b64(ask({ find: 'zebra', replace: 'lion', places: [T('plain')] }))});${all}call_user_func($R.'start_replace',$id);return $id;`);
let died = false;
try {
  php(`$n=0;add_filter('query',function($q)use(&$n){static $wrote=false;if($wrote)posix_kill(getmypid(),9);if(preg_match('/^UPDATE .*opr_plain/',$q)&&++$n===7)$wrote=true;return $q;});${all}return 1;`);
} catch { died = true; }
const lost = php(`return array((int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}opr_plain WHERE t LIKE 'lion %'"),call_user_func($R.'count_rows','${run2}')[2]['rows']);`);
check('killed in the middle of a row', died && lost[0] === 7 && lost[1] === 6, JSON.stringify([died, lost]));
const ended = php(`${all}return call_user_func($R.'runs')['${run2}'];`);
check('it goes on to the end, and that row has its way back too', ended.state === 'done' && ended.changed === 300, JSON.stringify(ended));
undo(run2);
check('and all of it can be undone', table('plain') === start[2]);

// Stop, go on, and somebody else's work in the meantime.
const stopped = php(`$id=call_user_func($R.'start_search',${b64(ask({ find: 'zebra', replace: 'lion', places: [T('two')] }))});${all}call_user_func($R.'start_replace',$id);$busy=call_user_func($R.'start_search',${b64(ask({ find: 'horse', replace: 'cow' }))});call_user_func($R.'step',0.0001);call_user_func($R.'stop');$s=call_user_func($R.'runs')[$id];call_user_func($R.'start_replace',$id);${all}return array($id,is_wp_error($busy),$s,call_user_func($R.'runs')[$id]);`);
check('one work at a time', stopped[1] === true);
check('stopped and taken up again', stopped[2].state === 'stopped' && stopped[2].changed > 0 && stopped[2].changed < 240 && stopped[3].changed === 240, JSON.stringify(stopped));
php(`$wpdb->query("UPDATE {$p}opr_two SET t='mine' WHERE b=5");$wpdb->query("DELETE FROM {$p}opr_two WHERE b=6");return 1;`);
const mine = undo(stopped[0]);
check('undo leaves what somebody has changed since', mine[1].kept === 2 && php(`return $wpdb->get_var("SELECT t FROM {$p}opr_two WHERE b=5");`) === 'mine' && php(`return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}opr_two WHERE t LIKE 'zebra %'");`) === 238, JSON.stringify(mine));

deep({ php, change, undo, ask, b64, all });

// On the page: look, untick one, replace, undo.
php(`wp_insert_post(array('post_title'=>'Pagetest one','post_status'=>'publish'));wp_insert_post(array('post_title'=>'Pagetest two','post_status'=>'publish'));return 1;`);
const works = async (page) => {
  for (let i = 0; i < 80; i++) {
    const box = page.text.match(/data-openplug-job="([^"]*)"/)?.[1];
    if (!box) return page;
    const job = JSON.parse(box.replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&#0?39;/g, "'"));
    const answer = JSON.parse((await admin.post(job.url, { action: job.action, _ajax_nonce: job.nonce })).text);
    if (answer.data.done) page = await admin.follow(await admin.open(job.back));
  }
  return page;
};
const fields = form((await admin.open(PAGE)).text, 'openplug_replace_search').filter(([k]) => !['find', 'replace'].includes(k)).concat([['find', 'Pagetest'], ['replace', '<script>alert(1)</script>']]);
let page = await works(await admin.follow(await admin.post(POST, fields)));
check('the page shows what it found, as text', page.text.includes('Pagetest') && !page.text.includes('<script>alert(1)</script>'), page.status);
const picks = form(page.text, 'openplug_replace_pick"').filter(([k]) => k !== 'picked[]');
const shown = picks.filter(([k]) => k === 'shown[]').map(([, v]) => v);
page = await admin.follow(await admin.post(POST, picks.concat(shown.slice(1).map((v) => ['picked[]', v]))));
page = await works(await admin.follow(await admin.post(POST, form(page.text, 'openplug_replace_go'))));
const titles = () => php(`return $wpdb->get_col("SELECT post_title FROM $wpdb->posts WHERE post_title LIKE '%one' OR post_title LIKE '%two' ORDER BY ID");`);
check('what is left out does not change', shown.length === 2 && titles().filter((t) => t.startsWith('Pagetest')).length === 1, JSON.stringify([shown, titles()]));
page = await works(await admin.follow(await admin.post(POST, form(page.text, 'openplug_replace_undo'))));
check('undo from the page', titles().filter((t) => t.startsWith('Pagetest')).length === 2 && !/critical error/.test(page.text), JSON.stringify(titles()));

// Who can.
wp('user', 'create', 'opred', 'opred@example.test', '--role=editor', '--user_pass=opred');
const editor = new Browser();
await editor.login('opred', 'opred');
check('not for editors', (await editor.open(PAGE)).status === 403 && [400, 403].includes((await editor.post(POST, fields)).status));
for (const action of ['search', 'go', 'undo', 'stop', 'pick', 'pick_all']) check(`${action} needs its key`, (await admin.post(POST, { action: `openplug_replace_${action}` })).status === 403);
check('not even an administrator who may not write scripts', php(`add_filter('map_meta_cap',function($c,$k){return 'unfiltered_html'===$k?array('do_not_allow'):$c;},10,2);return call_user_func($R.'may_replace');`) === false);

// Old values are forgotten after the time chosen.
php(`$r=get_option('openplug_replace_runs');foreach($r as &$x)$x['time']-=40*DAY_IN_SECONDS;update_option('openplug_replace_runs',$r);call_user_func($R.'tidy');return 1;`);
check('forgotten after the time chosen', php(`return array(count(call_user_func($R.'runs')),(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}openplug_replace_rows"));`).join() === '0,0');
const left = uninstall('openplug-replace');
check('nothing left', left.length === 0, left);
finish('replace');
