<?php
function ensure_category_icon_schema(PDO $pdo):void {
    $columns=$pdo->query('SHOW COLUMNS FROM categories')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('icon_path',$columns,true))$pdo->exec('ALTER TABLE categories ADD COLUMN icon_path VARCHAR(255) NULL DEFAULT NULL');
}
function category_icon_path($path):string {
    return is_string($path)&&preg_match('~^uploads/category_icons/[a-f0-9]{32}\.(png|jpg|jpeg|svg)$~D',$path)?$path:'';
}
function category_icon_html(array $category,int $size=22):string {
    $path=category_icon_path($category['icon_path']??'');$size=max(12,min(64,$size));
    if($path!=='')return '<img src="'.htmlspecialchars($path,ENT_QUOTES).'" width="'.$size.'" height="'.$size.'" alt="" class="category-custom-logo" style="object-fit:contain;vertical-align:middle;flex-shrink:0" loading="lazy">';
    $class=$category['icon_class']??'fas fa-tags';return '<i class="'.htmlspecialchars($class?:'fas fa-tags',ENT_QUOTES).'" aria-hidden="true"></i>';
}
function category_icon_svg(string $bytes):string {
    if(preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i',$bytes))throw new InvalidArgumentException('SVG must be a standalone static icon.');
    $old=libxml_use_internal_errors(true);$doc=new DOMDocument();$doc->resolveExternals=false;$doc->substituteEntities=false;
    try{
        if(!$doc->loadXML($bytes,LIBXML_NONET)||!$doc->documentElement||$doc->documentElement->localName!=='svg')throw new InvalidArgumentException('Invalid SVG image.');
        $elements=['svg','g','path','rect','circle','ellipse','line','polyline','polygon','defs','linearGradient','radialGradient','stop','clipPath','mask','title','desc','use'];
        $attributes=['xmlns','id','viewBox','width','height','x','y','x1','x2','y1','y2','cx','cy','r','rx','ry','fx','fy','fr','d','points','fill','fill-opacity','fill-rule','stroke','stroke-width','stroke-opacity','stroke-linecap','stroke-linejoin','stroke-miterlimit','stroke-dasharray','stroke-dashoffset','opacity','transform','gradientUnits','gradientTransform','spreadMethod','offset','stop-color','stop-opacity','clip-path','clip-rule','clipPathUnits','mask','maskUnits','maskContentUnits','preserveAspectRatio','version','href'];
        foreach($doc->getElementsByTagName('*') as $node){
            if(!in_array($node->localName,$elements,true)||($node->namespaceURI&&$node->namespaceURI!=='http://www.w3.org/2000/svg'))throw new InvalidArgumentException('SVG contains unsupported active or embedded content. Use a static SVG or PNG.');
            foreach($node->attributes as $attribute){$name=$attribute->localName;$value=$attribute->value;
                if(!in_array($name,$attributes,true)||($attribute->namespaceURI&&!in_array($attribute->namespaceURI,['http://www.w3.org/2000/xmlns/','http://www.w3.org/1999/xlink'],true)))throw new InvalidArgumentException('SVG contains unsupported attributes. Use a simple static SVG or PNG.');
                if($name==='xmlns'){if(!in_array($value,['http://www.w3.org/2000/svg','http://www.w3.org/1999/xlink'],true))throw new InvalidArgumentException('Invalid SVG namespace.');continue;}
                if($name==='href'&&!preg_match('/^#[a-zA-Z_][a-zA-Z0-9_.:-]*$/D',$value))throw new InvalidArgumentException('SVG cannot reference external files.');
                if(preg_match('/javascript:|data:|https?:|@import|expression\s*\(/i',$value))throw new InvalidArgumentException('SVG contains an external or active reference.');
                if(stripos($value,'url(')!==false&&!preg_match('/^url\(#[a-zA-Z_][a-zA-Z0-9_.:-]*\)$/D',$value))throw new InvalidArgumentException('SVG may reference only its own shapes.');
            }
        }
        return $doc->saveXML($doc->documentElement);
    }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
}
function validate_category_icon(array $file):array {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new InvalidArgumentException('Logo upload failed. Please choose the file again.');
    if(($file['size']??0)<1||$file['size']>2*1024*1024)throw new InvalidArgumentException('Logo must be nonempty and no larger than 2 MB.');
    $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['png','jpg','jpeg','svg'],true))throw new InvalidArgumentException('Choose a PNG, JPG or SVG logo.');
    if($ext==='svg')return ['ext'=>'svg','bytes'=>category_icon_svg(file_get_contents($file['tmp_name']))];
    $info=@getimagesize($file['tmp_name']);$expected=$ext==='png'?IMAGETYPE_PNG:IMAGETYPE_JPEG;
    if(!$info||$info[2]!==$expected||$info[0]>4096||$info[1]>4096)throw new InvalidArgumentException('Logo must be a valid PNG/JPG image up to 4096 pixels per side.');
    return ['ext'=>$ext,'bytes'=>null];
}
function save_category_icon_upload(array $file):string {
    if(!is_uploaded_file($file['tmp_name']??''))throw new InvalidArgumentException('Invalid logo upload.');
    $validated=validate_category_icon($file);$dir=__DIR__.'/uploads/category_icons/';
    if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Cannot create logo directory.');
    if(!file_exists($dir.'index.html'))file_put_contents($dir.'index.html','');
    if(!file_exists($dir.'.htaccess'))file_put_contents($dir.'.htaccess',"Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|cgi|exe)$\">\nRequire all denied\n</FilesMatch>\n");
    $name=bin2hex(random_bytes(16)).'.'.$validated['ext'];
    $ok=$validated['bytes']!==null?file_put_contents($dir.$name,$validated['bytes'])!==false:move_uploaded_file($file['tmp_name'],$dir.$name);
    if(!$ok)throw new RuntimeException('Could not save category logo.');
    return 'uploads/category_icons/'.$name;
}
function requested_category_icon_path(PDO $pdo,?int $id,array $input,array $upload):?string {
    if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)return save_category_icon_upload($upload);
    if(($input['icon_mode']??'keep')==='builtin')return null;
    if(!$id)return null;
    $q=$pdo->prepare('SELECT icon_path FROM categories WHERE id=?');$q->execute([$id]);return category_icon_path($q->fetchColumn())?:null;
}

function cleanup_unsaved_category_icon(PDO $pdo,?string $path):void {
    if(!category_icon_path($path))return;
    $q=$pdo->prepare('SELECT COUNT(*) FROM categories WHERE icon_path=?');$q->execute([$path]);
    if(!$q->fetchColumn())@unlink(__DIR__.'/'.$path);
}
