<?php
$server=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
if(!$server) { throw new RuntimeException($error); }
echo stream_socket_get_name($server,false)."\n"; flush();
while($client=@stream_socket_accept($server,30)) {
    stream_set_timeout($client,3);
    $first=fgets($client);
    if($first===false) { fclose($client); continue; }
    [$method,$target]=explode(' ',trim($first),3);
    $headers=[];
    while(($line=fgets($client))!==false && trim($line)!=='') {
        [$key,$value]=explode(':',$line,2); $headers[strtolower(trim($key))]=trim($value);
    }
    $body=''; $length=(int)($headers['content-length']??0);
    while(strlen($body)<$length && !feof($client)) { $body.=fread($client,$length-strlen($body)); }
    $path=parse_url($target,PHP_URL_PATH);
    $status='200 OK'; $mime='application/json'; $extra='';
    if($path==='/status') { $status='503 Service Unavailable'; $mime='text/plain'; $response='unavailable'; }
    elseif($path==='/serialized') { $mime='application/vnd.php.serialized'; $response=serialize(['name'=>'Ada']); }
    elseif($path==='/xml') { $mime='application/xml'; $response='<?xml version="1.0"?><result><name>Ada</name></result>'; }
    elseif($path==='/redirect') { $status='302 Found'; $extra="Location: /echo\r\n"; $response=''; }
    else { $response=json_encode(['method'=>$method,'target'=>$target,'headers'=>$headers,'body'=>$body],JSON_THROW_ON_ERROR); }
    if($method==='HEAD') { $response=''; }
    fwrite($client,"HTTP/1.1 $status\r\nContent-Type: $mime\r\nX-Lifecycle: yes\r\n".$extra.'Content-Length: '.strlen($response)."\r\nConnection: close\r\n\r\n".$response);
    fclose($client);
}
