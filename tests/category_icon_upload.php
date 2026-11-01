<?php
require __DIR__.'/../category_icon_helper.php';
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#2459ba" d="M0 0h24v24H0z"/></svg>';
if(strpos(category_icon_svg($svg),'path')===false)throw new RuntimeException('Static SVG rejected');
foreach(['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>','<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>','<svg xmlns="http://www.w3.org/2000/svg"><use href="https://invalid.test/a.svg"/></svg>','<!DOCTYPE svg [<!ENTITY bad SYSTEM "file:///secret">]><svg/>','<svg xmlns="http://www.w3.org/2000/svg"><foreignObject/></svg>','<svg xmlns="http://www.w3.org/2000/svg"><path fill="url(https://invalid.test/x)"/></svg>'] as $bad){try{category_icon_svg($bad);throw new LogicException('Unsafe SVG accepted');}catch(InvalidArgumentException $e){}}
if(category_icon_path('../logo.svg')!==''||category_icon_path('https://invalid.test/a.png')!=='')throw new RuntimeException('Invalid path accepted');
$path='uploads/category_icons/'.str_repeat('a',32).'.svg';if(strpos(category_icon_html(['icon_path'=>$path],24),'<img')!==0)throw new RuntimeException('Uploaded icon not rendered');
if(strpos(category_icon_html(['icon_class'=>'fas fa-print']),'<i')!==0)throw new RuntimeException('Built-in renderer broken');
$t=tempnam(sys_get_temp_dir(),'category-icon-');try{file_put_contents($t,$svg);$file=['name'=>'logo.svg','size'=>strlen($svg),'error'=>0,'tmp_name'=>$t];if(validate_category_icon($file)['ext']!=='svg')throw new RuntimeException('Valid upload rejected');
foreach([array_merge($file,['size'=>3*1024*1024]),array_merge($file,['name'=>'logo.php']),array_merge($file,['name'=>'logo.png']),array_merge($file,['size'=>0])] as $bad){try{validate_category_icon($bad);throw new LogicException('Invalid file accepted');}catch(InvalidArgumentException $e){}}
}finally{unlink($t);}echo "PASS: static SVG, active/external SVG rejection, file type/size checks, safe paths and built-in/custom rendering.\n";
