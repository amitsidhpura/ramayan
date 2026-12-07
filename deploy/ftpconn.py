# Shared FTP helper: reads .env literally (no shell), connects with explicit TLS.
import ftplib, ssl, socket, sys
def env():
    out = {}
    for line in open('.env', encoding='utf-8'):
        line = line.strip()
        if line and not line.startswith('#') and '=' in line:
            k, v = line.split('=', 1); out[k.strip()] = v.strip()
    return out
def cert_names(host, port):
    ctx = ssl.create_default_context(); ctx.check_hostname = False; ctx.verify_mode = ssl.CERT_NONE
    f = ftplib.FTP_TLS(context=ctx); f.connect(host, port, timeout=30); f.auth()
    der = f.sock.getpeercert(binary_form=True); f.close()
    import subprocess, tempfile, os
    p = tempfile.mktemp(suffix='.der'); open(p, 'wb').write(der)
    r = subprocess.run(['openssl', 'x509', '-inform', 'der', '-in', p, '-noout', '-subject', '-ext', 'subjectAltName', '-dates'], capture_output=True, text=True)
    os.remove(p); return r.stdout + r.stderr
def connect(verify_host=None):
    e = env(); host = e['FTP_HOST']; port = int(e.get('FTP_PORT', 21))
    ctx = ssl.create_default_context()
    if verify_host:
        ctx.check_hostname = True
        class F(ftplib.FTP_TLS):
            def connect2(self):
                pass
        f = ftplib.FTP_TLS(context=ctx); f.connect(verify_host, port, timeout=60)
    else:
        f = ftplib.FTP_TLS(context=ctx); f.connect(host, port, timeout=60)
    f.login(e['FTP_USER'], e['FTP_PASS']); f.prot_p(); return f
if __name__ == '__main__':
    e = env(); print(cert_names(e['FTP_HOST'], int(e.get('FTP_PORT', 21))))
