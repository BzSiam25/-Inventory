<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$skip=['.git','vendor','node_modules','phpmyadmin','uploads','backups'];$count=0;$errors=[];
$walk=function($directory)use(&$walk,$skip,&$count,&$errors){
 foreach(new DirectoryIterator($directory) as $file){if($file->isDot())continue;if($file->isDir()){if(!in_array($file->getFilename(),$skip,true))$walk($file->getPathname());continue;}if(strtolower($file->getExtension())!=='php')continue;
  try{token_get_all(file_get_contents($file->getPathname()),TOKEN_PARSE);$count++;}catch(ParseError $e){$errors[]=$file->getPathname().':'.$e->getLine().' '.$e->getMessage();}
 }
};$walk($root);
foreach($errors as $error)fwrite(STDERR,$error.PHP_EOL);
echo $count.' PHP files parsed; '.count($errors).' syntax errors.'.PHP_EOL;exit($errors?1:0);
