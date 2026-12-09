# Upload the site to public_html/ramayana over verified FTPS. Resumable: skips files already there at the same size.
# Usage: python -I deploy/upload.py app      (protection, PHP, plan pages, readings)
#        python -I deploy/upload.py sources  (the PDFs in sources/)
#        python -I deploy/upload.py files <path> ...  (exactly these files, always sent; paths relative to the project root,
#                                                    deploy/web/<f> goes to <f>)
import sys, os, io, time, ftplib
sys.path.insert(0, os.path.dirname(__file__)); import ftpconn

REMOTE = 'public_html/ramayana'
DENY = open('deploy/web/deny.htaccess', 'rb').read()

def app_files():
    yield ('.htaccess', 'deploy/web/.htaccess')
    for d in ('data', 'readings', 'sources', 'assets'):
        yield (f'{d}/.htaccess', DENY)
    yield ('config.php', 'deploy/config.php')
    for f in ('auth.php', 'api.php', 'file.php', 'index.php', 'viewer.php', 'manifest.webmanifest', 'sw.js'):
        yield (f, f'deploy/web/{f}')
    for f in sorted(os.listdir('deploy/web/icons')):                                     # the installed app's icons (public)
        yield (f'icons/{f}', f'deploy/web/icons/{f}')
    yield ('reading-plan.html', 'reading-plan.html')
    yield ('cross-reference.html', 'cross-reference.html')
    yield ('assets/fonts/NotoSerif-Regular.ttf', 'assets/fonts/NotoSerif-Regular.ttf')   # headings of the plan, via file.php
    yield ('assets/glossary.json', 'assets/glossary.json')                               # word meanings in viewer.php, via file.php
    for root, _, names in os.walk('assets/pdfjs'):                                       # the PDF viewer's library, via file.php
        for f in sorted(names):
            p = os.path.join(root, f).replace(os.sep, '/')
            yield (p, p)
    for f in sorted(os.listdir('readings/pdf')):
        yield (f'readings/pdf/{f}', f'readings/pdf/{f}')

def source_files():
    for sub in ('daily-v2', 'daily', 'princeton', 'critical-edition'):
        for f in sorted(os.listdir(f'sources/{sub}')):
            if f.endswith('.pdf'):
                yield (f'sources/{sub}/{f}', f'sources/{sub}/{f}')

def ensure_dirs(ftp, path, made):
    parts = path.split('/')[:-1]
    for i in range(1, len(parts) + 1):
        d = '/'.join(parts[:i])
        if d in made: continue
        try: ftp.mkd(d)
        except ftplib.error_perm: pass
        made.add(d)

def main(which, only=()):
    ftp = ftpconn.connect(verify_host='server61.hostingraja.org')
    try: ftp.mkd(REMOTE)
    except ftplib.error_perm: pass
    ftp.cwd(REMOTE)
    # 'files': exactly the paths given, always sent (a rebuilt PDF can keep its old size, which the size check would skip)
    files = [(f[len('deploy/web/'):] if f.startswith('deploy/web/') else f, f) for f in only] if which == 'files' else list(app_files() if which == 'app' else source_files())
    made, sent, skipped, total = set(), 0, 0, 0
    t0 = time.time()
    for i, (dst, src) in enumerate(files, 1):
        data = src if isinstance(src, bytes) else None
        size = len(data) if data is not None else os.path.getsize(src)
        ensure_dirs(ftp, dst, made)
        try:
            if which != 'files' and ftp.size(dst) == size and dst not in ('config.php',) and not dst.endswith(('.php', '.html', '.htaccess', '.webmanifest', '.js', '.json')):
                skipped += 1; continue
        except ftplib.error_perm:
            pass
        for attempt in range(3):
            try:
                with (io.BytesIO(data) if data is not None else open(src, 'rb')) as fh:
                    ftp.storbinary(f'STOR {dst}', fh, blocksize=256 * 1024)
                break
            except (ftplib.all_errors) as e:
                print(f'  retry {dst}: {type(e).__name__}', flush=True)
                try: ftp.quit()
                except Exception: pass
                time.sleep(3)
                ftp = ftpconn.connect(verify_host='server61.hostingraja.org'); ftp.cwd(REMOTE)
        else:
            print(f'FAILED {dst}', flush=True); continue
        sent += 1; total += size
        if size > 5e6 or i % 25 == 0 or i == len(files):
            print(f'{i}/{len(files)} {dst} ({size/1e6:.1f} MB) · {total/1e6:.0f} MB in {time.time()-t0:.0f}s', flush=True)
    for d in ('data',):
        try: ftp.sendcmd(f'SITE CHMOD 700 {d}')
        except ftplib.all_errors: pass
    ftp.quit()
    print(f'done: {sent} uploaded, {skipped} already there, {total/1e6:.1f} MB', flush=True)

if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2:])
