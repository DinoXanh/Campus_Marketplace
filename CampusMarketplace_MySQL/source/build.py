import re, sys, unicodedata, os
ROOT='/tmp/claude-0/-home-claude/973e9456-772d-5a4a-a855-ae8e4a675fe9/scratchpad/mysql'
SRC=ROOT+'/src'; OUT=ROOT+'/out'
def rd(n): return open(f'{SRC}/{n}',encoding='utf8').read()

# ---- bảng bỏ dấu tiếng Việt
groups={'a':'àáạảãâầấậẩẫăằắặẳẵ','e':'èéẹẻẽêềếệểễ','i':'ìíịỉĩ','o':'òóọỏõôồốộổỗơờớợởỡ','u':'ùúụủũưừứựửữ','y':'ỳýỵỷỹ','d':'đ'}
vf=''.join(groups.values()); vt=''.join(k*len(v) for k,v in groups.items())
vf=unicodedata.normalize('NFC',vf); assert len(vf)==len(vt)==67, (len(vf),len(vt))
TBL='ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'

errors=[]
def expand_raise(text,name):
    parts=re.split(r'(\$\$)',text); out=[]
    for blk in parts:
        if 'RAISE ' in blk:
            for m in re.finditer(r'RAISE\s+(.+?);',blk,flags=re.S):
                if ';' in m.group(1): errors.append(f'; trong RAISE: {name}')
            blk=re.sub(r'^([ \t]*)RAISE\s+(.+?);',
                       lambda m: f"{m.group(1)}SET v_msg = LEFT({m.group(2).strip()}, 120);\n{m.group(1)}SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;",
                       blk,flags=re.S|re.M)
            blk,n=re.subn(r'^BEGIN[ \t]*$',"BEGIN\n    DECLARE v_msg VARCHAR(255) DEFAULT NULL;",blk,count=1,flags=re.M)
            if n!=1: errors.append(f'không tìm thấy BEGIN: {name}: {blk[:80]!r}')
        out.append(blk)
    return ''.join(out)

def prep(n,raise_=False):
    t=rd(n).replace('@@TBL@@',TBL).replace('@@VN_FROM@@',vf).replace('@@VN_TO@@',vt).replace('@@VN_N@@',str(len(vf)))
    return expand_raise(t,n) if raise_ else t

parts={'01':prep('01_schema.sql'),'02':prep('02_functions.sql',True),'03':prep('03_triggers.sql',True),
       '04':prep('04_procedures.sql',True),'05':prep('05_views.sql'),'06':prep('06_seed_reference.sql'),
       '07':prep('07_seed_demo.sql'),'08':prep('08_events.sql'),'09':prep('09_roles.sql'),'10':prep('10_smoke_test.sql',True)}

H0="""-- =====================================================================
--  CAMPUS MARKETPLACE - CƠ SỞ DỮ LIỆU MySQL 8.0.16+ / MariaDB 10.4+ (XAMPP, phpMyAdmin)
--  Import: phpMyAdmin > tab Nhập (Import) > chọn file > bộ ký tự utf-8 > Thực hiện
-- =====================================================================
SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
"""
CREATE_DB="""CREATE DATABASE IF NOT EXISTS campus_marketplace CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_marketplace;
"""
ALT="ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n\n"
def w(name,txt):
    open(f'{OUT}/{name}','w',encoding='utf8',newline='\n').write(txt)
core=''.join(parts[k]+'\n' for k in ['01','02','03','04','05','06'])
w('campus_marketplace.sql',H0+CREATE_DB+ALT+core)
w('campus_marketplace_no_create_db.sql',H0+ALT+core)
w('campus_marketplace_schema_only.sql',H0+CREATE_DB+ALT+parts['01']+'\n'+parts['05']+'\n'+parts['06'])
w('campus_marketplace_demo_data.sql',H0.split('SET SESSION')[0]+"SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';\nUSE campus_marketplace;\n"+parts['07'])
w('campus_marketplace_events.sql','USE campus_marketplace;\n'+parts['08'])
w('campus_marketplace_roles.sql',parts['09'])
w('campus_marketplace_smoke_test.sql','USE campus_marketplace;\n'+parts['10'])

# ================= LINT =================
full=core
tables=dict()
for m in re.finditer(r'CREATE TABLE (\w+) \((.*?)\n\) ENGINE',parts['01'],flags=re.S):
    cols=set()
    for line in m.group(2).split('\n'):
        mm=re.match(r'\s+`?(\w+)`?\s+(BIGINT|VARCHAR|DECIMAL|TINYINT|SMALLINT|INT|DATETIME|JSON|TEXT|ENUM)',line)
        if mm: cols.add(mm.group(1))
    tables[m.group(1)]=cols
views=set(re.findall(r'CREATE VIEW (\w+)',parts['05']))
print('bảng',len(tables),'view',len(views))
# 1. trigger: NEW./OLD. cột
for m in re.finditer(r'CREATE TRIGGER (\w+) (?:BEFORE|AFTER) (?:INSERT|UPDATE|DELETE) ON (\w+) FOR EACH ROW(.*?)\n(?:END\$\$)',parts['03'],flags=re.S):
    nm,tb,body=m.groups()
    if tb not in tables: errors.append(f'trigger {nm}: bảng {tb} không tồn tại'); continue
    for c in set(re.findall(r'\b(?:NEW|OLD)\.`?(\w+)`?',body)):
        if c not in tables[tb]: errors.append(f'trigger {nm}: cột {tb}.{c} không tồn tại')
ntrig=len(re.findall(r'CREATE TRIGGER',parts['03'])); print('trigger',ntrig)
# 2. routine gọi/định nghĩa
defined=set(re.findall(r'CREATE (?:FUNCTION|PROCEDURE) (\w+)',full))
called=set(re.findall(r'\b((?:sp|fn)_\w+)\s*\(',full))|set(re.findall(r'CALL (\w+)',full+parts['07']+parts['08']+parts['10']))
for c in sorted(called-defined): errors.append(f'gọi hàm/thủ tục chưa định nghĩa: {c}')
print('routine',len(defined))
# 3. cân bằng
for blk in re.split(r'\$\$',full):
    code=re.sub(r"'(?:[^']|'')*'",'',blk)
    code=re.sub(r'--[^\n]*','',code)
    if code.count('(')!=code.count(')'): errors.append(f'ngoặc lệch: {blk.strip()[:60]!r}')
    nb=len(re.findall(r'\bBEGIN\b',code)); ncase=len(re.findall(r'\bCASE\b',code))-len(re.findall(r'END CASE',code))
    nend=len(re.findall(r'\bEND\s*(?:;|$)',code,flags=re.M))
    if code.strip().startswith('DELIMITER') or 'CREATE' not in code: continue
    if nb!=nend-ncase: errors.append(f'BEGIN/END lệch ({nb} vs {nend-ncase}): {blk.strip()[:70]!r}')
    for kw in ('IF','WHILE'):
        a=len(re.findall(rf'\b{kw}\b(?!\s*\()(?!\s*NOT\s+EXISTS\s*$)',code))
    ni=len(re.findall(r'\bEND IF\b',code)); nif=len(re.findall(r'(?<!END )(?<!ELSE)\bIF\b(?!\s*\()(?!\s*EXISTS)',code))
    nif=len(re.findall(r'^\s*(?:ELSE)?IF\b|\bTHEN\b',code,flags=re.M))
    nthen=len(re.findall(r'\bTHEN\b',code)); ncasewhen=len(re.findall(r'\bWHEN\b[^;]*?\bTHEN\b',code))
    nelseif=len(re.findall(r'\bELSEIF\b',code))
    nendif=len(re.findall(r'\bEND IF\b',code))
    # mỗi IF...THEN (không CASE, không ELSEIF) cần END IF
    ifs=len(re.findall(r'^\s*IF\b.*?\bTHEN\b',code,flags=re.M|re.S))
    nw=len(re.findall(r'\bWHILE\b',code)); nwe=len(re.findall(r'\bEND WHILE\b',code))
    if nw!=nwe: errors.append(f'WHILE lệch: {blk.strip()[:60]!r}')
# 4. bảng tham chiếu
known=set(tables)|views|{'DUAL'}
for m in re.finditer(r'\b(?:FROM|JOIN|UPDATE|INSERT INTO|DELETE FROM)\s+(\w+)',re.sub(r"'(?:[^']|'')*'",'',re.sub(r'--[^\n]*','',full+parts['07']+parts['10']))):
    t=m.group(1)
    if t not in known and not re.match(r'(v_|o_|p_|test_results|\()',t) and t.upper() not in('SELECT',): errors.append(f'bảng/view lạ: {t}')
# 5. cột trong UPDATE ... SET
for m in re.finditer(r'UPDATE (\w+)\s+SET(.*?)(?:\bWHERE\b|;)',re.sub(r'--[^\n]*','',full),flags=re.S):
    t,setpart=m.groups()
    if t not in tables: continue
    for c in re.findall(r'(?:^|,)\s*`?(\w+)`?\s*=(?!=)',setpart.replace('\n',' ')):
        if c not in tables[t] and not c.startswith(('v_','o_','p_')): errors.append(f'UPDATE {t}: cột {c} không tồn tại')
# 6. cột trong INSERT INTO t (cols)
for m in re.finditer(r'INSERT INTO (\w+)\s*\(([^)]*)\)',re.sub(r'--[^\n]*','',full+parts['07']+parts['10'])):
    t,cols=m.groups()
    if t not in tables: continue
    for c in [x.strip().strip('`') for x in cols.split(',')]:
        if c not in tables[t]: errors.append(f'INSERT {t}: cột {c} không tồn tại')
# 7. DECLARE sau HANDLER
for blk in re.split(r'\$\$',full):
    seen=False
    for line in blk.split('\n'):
        s=line.strip()
        if 'HANDLER FOR' in s: seen=True
        elif s.startswith('DECLARE ') and seen: errors.append(f'DECLARE sau HANDLER: {s[:60]}')
        elif s.startswith('CREATE '): seen=False
print('LỖI:' if errors else 'Lint OK'); [print(' -',e) for e in errors]
for f in sorted(os.listdir(OUT)): print(f, os.path.getsize(f'{OUT}/{f}'))
