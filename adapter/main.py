from fastapi import FastAPI
from pydantic import BaseModel, Field
from cassandra.cluster import Cluster
from cassandra.query import BatchStatement
from cassandra.util import Date
from datetime import date
import time, re

app = FastAPI()

TABLES = ['diem_danh_theo_lop', 'diem_danh_theo_hoc_vien', 'ket_qua_theo_lop', 'ket_qua_theo_hoc_vien', 'diem_danh_theo_buoi']

INSERT_ATT_LOP = 'INSERT INTO diem_danh_theo_lop (ma_lop,ngay_diem_danh,ma_hv,co_mat,ly_do) VALUES (?,?,?,?,?)'
INSERT_ATT_HV = 'INSERT INTO diem_danh_theo_hoc_vien (ma_hv,ma_lop,ngay_diem_danh,co_mat,ly_do) VALUES (?,?,?,?,?)'
INSERT_ATT_SESSION = ('INSERT INTO diem_danh_theo_buoi (ma_buoi,ma_hv,ma_lop,ngay_diem_danh,co_mat,ly_do) '
                      'VALUES (?,?,?,?,?,?)')
SESSION_DDL = ('CREATE TABLE IF NOT EXISTS diem_danh_theo_buoi ('
               'ma_buoi text, ma_hv text, ma_lop text, ngay_diem_danh date, '
               'co_mat boolean, ly_do text, PRIMARY KEY ((ma_buoi), ma_hv))')
INSERT_GRADE = ('INSERT INTO {table} (ma_lop,ma_hv,diem_15p1,diem_15p2,diem_giua_ky,'
                'diem_cuoi_ky,diem_tong_ket,ghi_chu) VALUES (?,?,?,?,?,?,?,?)')


@app.on_event('startup')
def startup():
    global session
    for _ in range(120):
        try:
            session = Cluster(['cassandra']).connect()
            break
        except Exception:
            time.sleep(3)
    else:
        raise RuntimeError('Cassandra unavailable')
    session.execute("CREATE KEYSPACE IF NOT EXISTS quanlytrungtam WITH replication = "
                    "{'class':'SimpleStrategy','replication_factor':1}")
    session.set_keyspace('quanlytrungtam')
    script = re.sub(r'--[^\n]*', '', open('seed.cql').read())
    for q in script.split(';'):
        if q.strip().upper().startswith('CREATE TABLE'):
            session.execute(q)
    # Bảng điểm danh theo buổi: khóa chính là mã buổi, thêm dần để không phá dữ liệu cũ
    session.execute(SESSION_DDL)
    session.execute('CREATE TABLE IF NOT EXISTS seed_state (id text PRIMARY KEY)')
    if not session.execute("SELECT id FROM seed_state WHERE id='initial'").one():
        for q in script.split(';'):
            if q.strip().upper().startswith('INSERT'):
                session.execute(q)
        session.execute("INSERT INTO seed_state (id) VALUES ('initial')")


def att_row(r):
    return dict(r._asdict(), ngay_diem_danh=str(r.ngay_diem_danh))


@app.get('/health')
def health():
    session.execute('SELECT release_version FROM system.local')
    return {'ok': True}


@app.get('/stats')
def stats():
    out = {}
    for table in TABLES:
        out[table] = session.execute(f'SELECT COUNT(*) AS c FROM {table}').one().c
    return out


@app.get('/attendance/student/{ma_hv}')
def attendance_of_student(ma_hv: str):
    rows = session.execute(session.prepare(
        'SELECT * FROM diem_danh_theo_hoc_vien WHERE ma_hv=?'), [ma_hv])
    return [att_row(r) for r in rows]


@app.get('/attendance/session/{ma_buoi}')
def attendance_of_session(ma_buoi: str):
    rows = session.execute(session.prepare(
        'SELECT * FROM diem_danh_theo_buoi WHERE ma_buoi=?'), [ma_buoi])
    return [att_row(r) for r in rows]


@app.get('/attendance/{cls}/{day}')
def attendance(cls: str, day: date):
    rows = session.execute(session.prepare(
        'SELECT * FROM diem_danh_theo_lop WHERE ma_lop=? AND ngay_diem_danh=?'), [cls, Date(day)])
    return [att_row(r) for r in rows]


def flush(prepared, rows, chunk=100):
    """Ghi theo lô nhỏ để không vượt ngưỡng batch của Cassandra."""
    saved = 0
    for start in range(0, len(rows), chunk):
        batch = BatchStatement()
        for row in rows[start:start + chunk]:
            batch.add(prepared, row)
        session.execute(batch)
        saved += len(rows[start:start + chunk])
    return saved


@app.post('/repair')
def repair():
    """Đồng bộ lại 2 bảng đọc theo chiều còn thiếu (chống lệch do seed/ghi dở)."""
    have_att = {(r.ma_hv, r.ma_lop, str(r.ngay_diem_danh))
                for r in session.execute('SELECT ma_hv, ma_lop, ngay_diem_danh FROM diem_danh_theo_hoc_vien')}
    missing_att = [(r.ma_hv, r.ma_lop, r.ngay_diem_danh, r.co_mat, r.ly_do)
                   for r in session.execute('SELECT * FROM diem_danh_theo_lop')
                   if (r.ma_hv, r.ma_lop, str(r.ngay_diem_danh)) not in have_att]
    att = flush(session.prepare(INSERT_ATT_HV), missing_att)

    have_grade = {(r.ma_hv, r.ma_lop)
                  for r in session.execute('SELECT ma_hv, ma_lop FROM ket_qua_theo_hoc_vien')}
    missing_grade = [(r.ma_lop, r.ma_hv, r.diem_15p1, r.diem_15p2, r.diem_giua_ky,
                      r.diem_cuoi_ky, r.diem_tong_ket, r.ghi_chu)
                     for r in session.execute('SELECT * FROM ket_qua_theo_lop')
                     if (r.ma_hv, r.ma_lop) not in have_grade]
    gr = flush(session.prepare(INSERT_GRADE.format(table='ket_qua_theo_hoc_vien')), missing_grade)

    have_grade_lop = {(r.ma_lop, r.ma_hv)
                      for r in session.execute('SELECT ma_lop, ma_hv FROM ket_qua_theo_lop')}
    missing_grade_lop = [(r.ma_lop, r.ma_hv, r.diem_15p1, r.diem_15p2, r.diem_giua_ky,
                          r.diem_cuoi_ky, r.diem_tong_ket, r.ghi_chu)
                         for r in session.execute('SELECT * FROM ket_qua_theo_hoc_vien')
                         if (r.ma_lop, r.ma_hv) not in have_grade_lop]
    gr += flush(session.prepare(INSERT_GRADE.format(table='ket_qua_theo_lop')), missing_grade_lop)

    return {'ok': True, 'attendance': att, 'grades': gr}


class Attendance(BaseModel):
    ma_lop: str
    ma_hv: str
    ngay_diem_danh: date
    co_mat: bool
    ly_do: str = ''
    ma_buoi: str | None = None


def save_attendance_rows(rows):
    batch = BatchStatement()
    p_lop = session.prepare(INSERT_ATT_LOP)
    p_hv = session.prepare(INSERT_ATT_HV)
    p_session = session.prepare(INSERT_ATT_SESSION)
    for a in rows:
        d = Date(a.ngay_diem_danh)
        batch.add(p_lop, [a.ma_lop, d, a.ma_hv, a.co_mat, a.ly_do])
        batch.add(p_hv, [a.ma_hv, a.ma_lop, d, a.co_mat, a.ly_do])
        if a.ma_buoi:
            batch.add(p_session, [a.ma_buoi, a.ma_hv, a.ma_lop, d, a.co_mat, a.ly_do])
    session.execute(batch)
    return len(rows)


@app.post('/attendance')
def save_attendance(a: Attendance):
    saved = save_attendance_rows([a])
    return {'ok': True, 'saved': saved}


@app.post('/attendance/bulk')
def save_attendance_bulk(rows: list[Attendance]):
    saved = 0
    for start in range(0, len(rows), 100):
        saved += save_attendance_rows(rows[start:start + 100])
    return {'ok': True, 'saved': saved}


class Grade(BaseModel):
    ma_lop: str
    ma_hv: str
    diem_15p1: float = Field(ge=0, le=10)
    diem_15p2: float = Field(ge=0, le=10)
    diem_giua_ky: float = Field(ge=0, le=10)
    diem_cuoi_ky: float = Field(ge=0, le=10)
    diem_tong_ket: float = Field(ge=0, le=10)
    ghi_chu: str = ''


def save_grade_rows(rows):
    batch = BatchStatement()
    for table in ['ket_qua_theo_lop', 'ket_qua_theo_hoc_vien']:
        prepared = session.prepare(INSERT_GRADE.format(table=table))
        for g in rows:
            batch.add(prepared, [g.ma_lop, g.ma_hv, g.diem_15p1, g.diem_15p2,
                                 g.diem_giua_ky, g.diem_cuoi_ky, g.diem_tong_ket, g.ghi_chu])
    session.execute(batch)
    return len(rows)


@app.post('/grades')
def grades(g: Grade):
    return {'ok': True, 'saved': save_grade_rows([g])}


@app.post('/grades/bulk')
def grades_bulk(rows: list[Grade]):
    saved = 0
    for start in range(0, len(rows), 50):
        saved += save_grade_rows(rows[start:start + 50])
    return {'ok': True, 'saved': saved}


@app.get('/grades/{kind}/{code}')
def read_grades(kind: str, code: str):
    if kind not in ['class', 'student']:
        return {'ok': False, 'error': 'kind phải là class hoặc student'}
    table, key = ('ket_qua_theo_lop', 'ma_lop') if kind == 'class' else ('ket_qua_theo_hoc_vien', 'ma_hv')
    rows = session.execute(session.prepare(f'SELECT * FROM {table} WHERE {key}=?'), [code])
    return [dict(r._asdict()) for r in rows]
