// What the second review found: texts written in another way, words that WordPress and page builders use to say what
// something is, accidents while it looks, and two windows. Called by test.mjs.
import { check } from './lib.mjs';

export function deep({ php, change, undo, ask, b64, all }) {
  const meta = (values) => php(`foreach(${b64(values)} as $k=>$x)$wpdb->insert($wpdb->postmeta,array('post_id'=>1,'meta_key'=>$k,'meta_value'=>$x));return 1;`);
  const get = (key) => php(`return $wpdb->get_var("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=1 AND meta_key='${key}'");`);
  const table = (name) => `table:${php('return $p;')}${name}`;

  // The same text, written in other ways.
  const old = 'https://deep-old.test/dir/a';
  meta({ deep_json: JSON.stringify({ a: JSON.stringify({ b: old }).replaceAll('/', '\\/') }).replaceAll('/', '\\/'), deep_accents: '{"a":"Caff\\u00c8 Zo\\u00e9 & Tom"}', deep_lines: 'Deepfirst\r\nsecond', deep_space: '\n {"a":"Deepspace"}' });
  let one = change({ find: old, replace: 'https://deep-new.test/b' });
  check('JSON in JSON, with its slashes written twice', one.run.changed === 1 && JSON.parse(JSON.parse(get('deep_json')).a).b === 'https://deep-new.test/b', get('deep_json'));
  one = change({ find: 'caffè zoé & tom', replace: 'Bar "è"', capitals: 0 });
  check('letters with accents written as codes, capitals or not', one.run.changed === 1 && JSON.parse(get('deep_accents')).a === 'Bar "è"', get('deep_accents'));
  one = change({ find: 'Deepfirst\nsecond', replace: 'one' });
  check('a text on two lines, however they end', one.run.changed === 1 && get('deep_lines') === 'one', get('deep_lines'));
  change({ find: 'Deepspace', replace: 'say "hi"' });
  check('JSON after an empty line', get('deep_space') === '\n {"a":"say \\"hi\\""}', get('deep_space'));
  const link = php(`$wpdb->insert($wpdb->posts,array('post_title'=>'x','post_name'=>'deep-nav','post_status'=>'publish','post_type'=>'wp_navigation','post_excerpt'=>'','to_ping'=>'','pinged'=>'','post_content_filtered'=>'','post_content'=>'<!-- wp:navigation-link {"label":"Deeptom \\u0026amp; Co","url":"/x"} /-->'));return $wpdb->insert_id;`);
  change({ find: 'Deeptom & Co', replace: 'Ann & Co' });
  check('a sign of HTML in the comment of a block', php(`return get_post(${link})->post_content;`) === '<!-- wp:navigation-link {"label":"Ann \\u0026amp; Co","url":"/x"} /-->', php(`return get_post(${link})->post_content;`));

  // Lists without their end, and expressions on what can't be read: told, and left alone.
  const cut = 'a:2:{s:1:"u";s:8:"Deepcut1";s:1:"v";s:9:"abc';
  meta({ deep_cut: cut });
  php(`$wpdb->query("INSERT INTO $wpdb->postmeta (post_id,meta_key,meta_value) VALUES (1,'deep_big',CONCAT('Deepbig ',REPEAT('a',3000000)))");return 1;`);
  one = change({ find: 'Deepcut\\d', replace: 'much longer', regex: 1 });
  check('a list cut short is left alone, and told', one.run.skipped === 1 && get('deep_cut') === cut && /its end is missing/.test(one.notes), JSON.stringify(one));
  one = change({ find: 'Deepbig (a|b|aa)+c', replace: 'x', regex: 1 });
  check('what is too complex to look at is told', one.run.skipped === 1 && one.notes.some((n) => /too complex/.test(n)), JSON.stringify(one));
  php(`$wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key='deep_big'");return 1;`);

  // Words that say what something is.
  const heading = [{ id: 'a', elType: 'widget', settings: { title: 'Our heading' }, widgetType: 'heading' }];
  meta({ _elementor_data: JSON.stringify(heading) });
  const field = php(`$m=wp_create_nav_menu('deep');wp_update_nav_menu_item($m,0,array('menu-item-title'=>'x','menu-item-url'=>'/a','menu-item-status'=>'publish','menu-item-type'=>'custom'));update_option('permalink_structure','/deepblog/%postname%/');update_option('category_base','deepblog-kinds');
    return wp_insert_post(array('post_type'=>'acf-field','post_title'=>'Deep price','post_excerpt'=>'deep_price','post_status'=>'publish','post_content'=>serialize(array('type'=>'text'))));`);
  const kinds = () => php(`wp_cache_flush();return array(get_option('permalink_structure'),get_option('category_base'),wp_json_encode(get_option('sidebars_widgets')),$wpdb->get_col("SELECT DISTINCT meta_value FROM $wpdb->postmeta WHERE meta_key IN ('_menu_item_type','_menu_item_object') ORDER BY 1"),get_post(${field})->post_excerpt);`);
  const before = kinds();
  const done = [['heading', 'title'], ['deepblog', 'news'], ['block', 'blocco'], ['custom', 'bespoke'], ['deep_price', 'cost']].map(([find, replace]) => change({ find, replace }));
  check('a widget of a page builder stays what it is', JSON.stringify(JSON.parse(get('_elementor_data'))) === JSON.stringify(heading).replace('Our heading', 'Our title'), get('_elementor_data'));
  check('permalinks, places of widgets, kinds of menu items and names of custom fields stay', JSON.stringify(kinds()) === JSON.stringify(before), JSON.stringify([before, kinds()]));
  done.reverse().forEach((run) => run.id && undo(run.id));
  php(`update_option('permalink_structure','/%postname%/');update_option('category_base','');flush_rewrite_rules();return 1;`);

  // Other people's tables: columns of JSON, and keys made of bytes.
  php(`$wpdb->query("CREATE TABLE {$p}opr_json (id INT PRIMARY KEY, j JSON)");$wpdb->query("INSERT INTO {$p}opr_json VALUES (1,'{\\"zz\\":\\"Deepjs/è\\",\\"a\\":[1.50]}')");$wpdb->query("CREATE TABLE {$p}opr_bytes (id BINARY(4) PRIMARY KEY, t TEXT)");$wpdb->query("INSERT INTO {$p}opr_bytes VALUES (0xFF00FE01,'Deepbytes'),(0xFF00FE02,'Deepbytes')");return 1;`);
  const json = () => php(`return $wpdb->get_var("SELECT j FROM {$p}opr_json");`);
  const first = json();
  one = change({ find: 'Deepjs/', replace: 'new "x"/', places: [table('opr_json')] });
  check('a column of JSON', one.run.changed === 1 && JSON.parse(json()).zz === 'new "x"/è', json());
  undo(one.id);
  check('and back', json() === first, json());
  one = change({ find: 'Deepbytes', replace: 'x', places: [table('opr_bytes')] });
  check('rows that can not be told apart are left, and told', one.run.skipped === 2 && one.run.changed === 0 && /can't be written down/.test(one.notes), JSON.stringify(one));

  // The server dies while it looks: what had been found is not counted twice, or it would be replaced twice.
  const looked = php(`for($i=0;$i<120;$i++)$wpdb->insert($wpdb->postmeta,array('post_id'=>1,'meta_key'=>"deep_kill$i",'meta_value'=>"Deepkill $i"));return call_user_func($R.'start_search',${b64(ask({ find: 'Deepkill', replace: 'Deepkills' }))});`);
  let died = 0;
  for (let i = 0; i < 2; i++) {
    try {
      php(`$n=0;add_filter('query',function($q)use(&$n){if(false!==strpos($q,'openplug_replace_rows')&&0===strpos($q,'INSERT'))$n++;if($n&&preg_match('/^UPDATE .*openplug_replace_job/s',$q))posix_kill(getmypid(),9);return $q;});${all}return 1;`);
    } catch { died++; }
  }
  const killed = php(`${all}$f=call_user_func($R.'runs')['${looked}']['found'];call_user_func($R.'start_replace','${looked}');${all}return array($f,(int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key LIKE 'deep_kill%' AND meta_value LIKE 'Deepkills %'"),(int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_value LIKE 'Deepkillss%'"));`);
  check('killed while it looks: each spot once', died === 2 && killed.join() === '120,120,0', JSON.stringify([died, killed]));

  // Another window stops it and asks for the way back while a server is still in the middle of some rows.
  const race = php(`for($i=0;$i<200;$i++)$wpdb->insert($wpdb->postmeta,array('post_id'=>1,'meta_key'=>"deep_race$i",'meta_value'=>"Deeprace $i"));
    $id=call_user_func($R.'start_search',${b64(ask({ find: 'Deeprace', replace: 'Zzrace' }))});${all}call_user_func($R.'start_replace',$id);
    $n=0;$done=false;add_filter('query',function($q)use(&$n,&$done,$id,$R){if(!$done&&0===strpos($q,'COMMIT')&&++$n===60){$done=true;call_user_func($R.'stop');call_user_func($R.'start_undo',$id);}return $q;});
    call_user_func($R.'step',5);${all}return array($done,call_user_func($R.'runs')[$id]['state'],(int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_value LIKE 'Zzrace%'"));`);
  check('undone from another window while it works: everything goes back', race.join() === 'true,undone,0', JSON.stringify(race));
  php(`$wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key LIKE 'deep%' OR (post_id=1 AND meta_key='_elementor_data')");foreach(array('opr_json','opr_bytes') as $t)$wpdb->query("DROP TABLE {$p}$t");wp_delete_post(${field},true);wp_delete_post(${link},true);wp_delete_nav_menu('deep');return 1;`);
}
