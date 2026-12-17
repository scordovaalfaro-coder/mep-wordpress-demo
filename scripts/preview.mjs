import http from 'node:http';
import path from 'node:path';
import { readFile, stat } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const assets=path.join(root,'wp-content/themes/mep-child/assets');
const preview=path.join(root,'preview');
const types={'.html':'text/html; charset=utf-8','.css':'text/css; charset=utf-8','.js':'text/javascript; charset=utf-8','.mjs':'text/javascript; charset=utf-8','.jpg':'image/jpeg','.ttf':'font/ttf','.txt':'text/plain; charset=utf-8'};
const server=http.createServer(async(req,res)=>{
  try{
    if(!['GET','HEAD'].includes(req.method)){res.writeHead(405,{'Allow':'GET, HEAD'});res.end('Este servidor solo muestra la interfaz.');return;}
    const pathname=decodeURIComponent(new URL(req.url,'http://localhost').pathname);
    let base,relative;
    if(pathname==='/'||pathname==='/index.html'){base=preview;relative='index.html';}
    else if(['/utilitarios','/utilitarios/'].includes(pathname)){base=preview;relative='utilitarios.html';}
    else if(pathname.startsWith('/assets/')){base=assets;relative=pathname.slice(8);}
    else if(/^\/downloads\/[a-z-]+\.txt$/.test(pathname)){base=path.join(preview,'downloads');relative=pathname.slice(11);}
    else{res.writeHead(404);res.end('No encontrado');return;}
    const file=path.resolve(base,relative);
    if(!file.startsWith(base+path.sep)||!types[path.extname(file)]||(await stat(file)).isDirectory()){res.writeHead(404);res.end('No encontrado');return;}
    const bytes=await readFile(file);
    const headers={'Content-Type':types[path.extname(file)],'Content-Length':bytes.length,'X-Content-Type-Options':'nosniff','Cache-Control':'no-store','Referrer-Policy':'strict-origin-when-cross-origin'};
    if(pathname.startsWith('/downloads/'))headers['Content-Disposition']=`attachment; filename="${path.basename(file)}"`;
    res.writeHead(200,headers);res.end(req.method==='HEAD'?undefined:bytes);
  }catch(error){res.writeHead(error instanceof URIError?400:404);res.end('Recurso no disponible');}
});
server.listen(Number(process.env.MEP_PREVIEW_PORT||8886),'127.0.0.1',()=>console.log(`MEP · Vista previa local: http://127.0.0.1:${server.address().port}/`));
server.on('error',error=>{console.error(error.code==='EADDRINUSE'?'Puerto ocupado. Usa MEP_PREVIEW_PORT con otro puerto.':error.message);process.exitCode=1;});
process.on('SIGINT',()=>server.close(()=>process.exit(0)));
