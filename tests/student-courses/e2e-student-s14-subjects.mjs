// Kiểm thử E2E S14 (MÔN-HỌC-1) – trang "Môn học của tôi" (/subjects): danh sách (chỉ môn của mình, sắp theo tên, số tài
// liệu), thêm/sửa môn (kiểm tra phía giao diện, trùng tên 422 từ máy chủ, lỗi máy chủ), xóa (409 subject_in_use khi còn
// tài liệu, xóa được khi không còn), liên kết "Xem tài liệu", trạng thái tải/rỗng/lỗi/thử lại, phân quyền, responsive,
// console. Gợi ý môn ở form tải tài liệu lấy từ "Môn học của tôi". CDP, Chrome headless, không cần package ngoài.
// Backend: mock-student-api.mjs (8003). Frontend: Vite dev 5174 (VITE_API_BASE_URL=http://localhost:8003/api).
// Usage: node e2e-student-s14-subjects.mjs <outDir>
// <outDir> phải là thư mục tạm NGOÀI repository: script xóa <outDir>/profile-s14 trước khi chạy.
import { spawn } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const outDir = process.argv[2]
const APP = 'http://localhost:5174'
const API = 'http://localhost:8003'
const port = 9391
const profile = join(outDir, 'profile-s14')
rmSync(profile, { recursive: true, force: true })
mkdirSync(join(outDir, 'shots'), { recursive: true })
const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--disable-gpu', '--no-first-run', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank'])
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
let wsUrl
for (let i = 0; i < 50 && !wsUrl; i++) { try { wsUrl = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page')?.webSocketDebuggerUrl } catch { /* Chrome chưa sẵn sàng */ } if (!wsUrl) await sleep(200) }
const ws = new WebSocket(wsUrl)
await new Promise((r) => ws.addEventListener('open', r))
let nextId = 1
const pending = new Map()
const consoleEntries = []
ws.addEventListener('message', ({ data }) => {
  const msg = JSON.parse(data)
  if (msg.id && pending.has(msg.id)) { pending.get(msg.id)(msg); pending.delete(msg.id); return }
  if (msg.method === 'Runtime.exceptionThrown') consoleEntries.push({ level: 'exception', text: msg.params.exceptionDetails.exception?.description ?? msg.params.exceptionDetails.text })
  else if (msg.method === 'Runtime.consoleAPICalled' && ['error', 'warning', 'assert'].includes(msg.params.type)) consoleEntries.push({ level: msg.params.type, text: msg.params.args.map((a) => a.value ?? a.description).join(' ') })
})
const send = (method, params = {}) => new Promise((resolve) => { const id = nextId++; pending.set(id, resolve); ws.send(JSON.stringify({ id, method, params })) })
const js = async (expression) => {
  const res = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
  if (res.result?.exceptionDetails) throw new Error(`JS error: ${res.result.exceptionDetails.exception?.description} in ${expression}`)
  return res.result?.result?.value
}
await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable')

const results = []
const apiLog = async () => (await (await fetch(`${API}/__log`)).json())
const control = (patch) => fetch(`${API}/__control`, { method: 'POST', body: JSON.stringify(patch) })
const resetMock = () => fetch(`${API}/__reset`, { method: 'POST' })
const PAGE = `document.querySelector('[data-testid="subjects-page"]')`
const DIALOG = `document.querySelector('[role="dialog"]')`
const check = async (name, ok, detail = '') => {
  results.push({ name, ok: Boolean(ok), detail })
  console.log(`${ok ? 'ĐẠT ' : 'LỖI '} ${name}${detail ? ' – ' + detail : ''}`)
  if (!ok) console.log('   ↳', JSON.stringify(await js(`({ url: location.pathname + location.search, page: (${PAGE}?.innerText ?? document.body.innerText).replace(/\\s+/g, ' ').slice(0, 500), dialog: (${DIALOG}?.innerText ?? '').replace(/\\s+/g, ' ').slice(0, 300) })`)))
}
const setRole = (role) => send('Network.setCookie', { name: 'mock_role', value: role, domain: 'localhost', path: '/' })
const go = async (path) => { await send('Page.navigate', { url: APP + path }); await sleep(1000) }
const waitFor = async (expr, ms = 6000) => { for (let t = 0; t < ms; t += 100) { if (await js(expr)) return true; await sleep(100) } return false }
const calls = async (since, filter) => (await apiLog()).filter((l) => l.at >= since && filter(l))
const isList = (l) => l.method === 'GET' && l.path === '/api/student/subjects'
const isWrite = (l) => ['POST', 'PATCH', 'DELETE'].includes(l.method) && l.path.startsWith('/api/student/subjects')
const listReady = `${PAGE}?.querySelector('[data-testid="subject-list"]') !== null`
const names = () => js(`[...document.querySelectorAll('[data-testid="subject-name"]')].map((e) => e.textContent.trim())`)
const card = (name) => `[...document.querySelectorAll('[data-testid="subject-card"]')].find((c) => c.querySelector('[data-testid="subject-name"]').textContent.trim() === ${JSON.stringify(name)})`
const clickTestId = (testid, scope = 'document') => js(`(() => { const el = ${scope}?.querySelector('[data-testid="${testid}"]'); if (!el || el.disabled) return false; el.click(); return true })()`)
const fillName = (value) => js(`(() => { const input = ${DIALOG}.querySelector('[data-testid="subject-name-input"]'); const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set; setter.call(input, ${JSON.stringify(value)}); input.dispatchEvent(new Event('input', { bubbles: true })); return input.value })()`)
const fillDescription = (value) => js(`(() => { const area = ${DIALOG}.querySelector('textarea'); const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set; setter.call(area, ${JSON.stringify(value)}); area.dispatchEvent(new Event('input', { bubbles: true })); return area.value })()`)
const dialogText = () => js(`${DIALOG}?.innerText ?? ''`)
const dialogOpen = () => js(`${DIALOG} !== null`)
const save = async () => { await clickTestId('subject-save', DIALOG); await sleep(700) }
const overflowAt = async (name, width) => {
  await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 600 })
  await sleep(500)
  const { result } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true })
  writeFileSync(join(outDir, 'shots', `s14-${name}-${width}.png`), Buffer.from(result.data, 'base64'))
  const overflow = await js('document.documentElement.scrollWidth - document.documentElement.clientWidth')
  await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false })
  return overflow
}

try {
  await resetMock()
  await send('Network.setCookie', { name: 'XSRF-TOKEN', value: 'x', domain: 'localhost', path: '/' })
  await setRole('student')

  // ---- 1. Đang tải → danh sách ----
  await control({ subjectsDelayMs: 1500 })
  let t0 = Date.now()
  await go('/subjects')
  await check('1. Đang tải: skeleton aria-busy', await js(`${PAGE}?.querySelector('[aria-busy="true"]') !== null`))
  await waitFor(listReady)
  await control({ subjectsDelayMs: 0 })
  await check('2. Gọi GET /student/subjects đúng 1 lần', (await calls(t0, isList)).length === 1)
  await check('3a. Chỉ môn của mình, sắp theo tên', JSON.stringify(await names()) === JSON.stringify(['Cơ sở dữ liệu', 'Giải tích']), JSON.stringify(await names()))
  await check('3b. Không lộ môn của người khác', !(await js(`${PAGE}.innerText`)).includes('Môn của người khác'))
  await check('3c. Tổng: "2 môn học · 2 tài liệu"', (await js(`document.querySelector('[data-testid="subject-summary"]').textContent.trim()`)) === '2 môn học · 2 tài liệu')
  const csdl = await js(`${card('Cơ sở dữ liệu')}.textContent.replace(/\\s+/g, ' ')`)
  await check('3d. Thẻ môn: số tài liệu và mô tả', csdl.includes('2 tài liệu') && csdl.includes('Học kỳ 1 – nhóm tài liệu SQL'))
  const docHref = await js(`new URL([...${card('Cơ sở dữ liệu')}.querySelectorAll('a')].find((a) => a.textContent.includes('Xem tài liệu')).href).search`)
  await check('3e. "Xem tài liệu" trỏ tới danh sách tài liệu lọc theo môn', new URLSearchParams(docHref).get('subject') === 'Cơ sở dữ liệu', docHref)

  // ---- 4. Thêm môn ----
  await clickTestId('subject-create')
  await sleep(300)
  await check('4a. Mở hộp thoại "Thêm môn học"', (await dialogText()).includes('Thêm môn học'))
  t0 = Date.now()
  await fillName('   ')
  await save()
  await check('4b. Tên trống → lỗi phía giao diện, không gọi API', (await dialogText()).includes('Vui lòng nhập tên môn học.') && (await calls(t0, isWrite)).length === 0)
  await fillName('cơ sở dữ liệu')
  await save()
  await check('4c. Trùng tên (khác hoa/thường) → lỗi 422 của máy chủ dưới ô tên, hộp thoại vẫn mở', (await dialogOpen()) && (await dialogText()).includes('Bạn đã có môn học với tên này.'))
  await control({ subjectWriteQueue: [{ status: 500, body: { message: 'Lỗi máy chủ' } }] })
  await fillName('Lập trình web')
  await fillDescription('  Vue và Laravel  ')
  await save()
  await check('4d. Lỗi máy chủ → thông báo lỗi chung trong hộp thoại', (await dialogOpen()) && (await js(`${DIALOG}.querySelector('[role="alert"], .text-error') !== null`)))
  t0 = Date.now()
  await save()
  await waitFor(`${card('Lập trình web')} !== undefined`)
  const created = (await calls(t0, isWrite))[0]
  await check('4e. Thêm thành công: POST đúng payload, đóng hộp thoại, thông báo, danh sách sắp lại theo tên', created?.method === 'POST' && !(await dialogOpen()) && (await js(`document.querySelector('[data-testid="subject-notice"]')?.textContent`))?.includes('Đã thêm môn “Lập trình web”') && JSON.stringify(await names()) === JSON.stringify(['Cơ sở dữ liệu', 'Giải tích', 'Lập trình web']), JSON.stringify(await names()))
  await check('4f. Mô tả được trim', (await js(`${card('Lập trình web')}.textContent`)).includes('Vue và Laravel') && !(await js(`${card('Lập trình web')}.textContent`)).includes('  Vue'))

  // ---- 5. Sửa môn ----
  await clickTestId('subject-edit', card('Giải tích'))
  await sleep(300)
  await check('5a. Hộp thoại "Sửa môn học" điền sẵn tên', (await dialogText()).includes('Sửa môn học') && (await js(`${DIALOG}.querySelector('[data-testid="subject-name-input"]').value`)) === 'Giải tích')
  await fillName('Giải tích 1')
  t0 = Date.now()
  await save()
  await waitFor(`${card('Giải tích 1')} !== undefined`)
  await check('5b. Đổi tên: PATCH, cập nhật danh sách và thông báo', (await calls(t0, isWrite))[0]?.method === 'PATCH' && (await js(`document.querySelector('[data-testid="subject-notice"]')?.textContent`))?.includes('Đã cập nhật môn “Giải tích 1”'))
  await clickTestId('subject-edit', card('Cơ sở dữ liệu'))
  await sleep(300)
  await check('5c. Sửa môn có tài liệu: báo đổi tên sẽ cập nhật 2 tài liệu', (await dialogText()).includes('Đổi tên sẽ cập nhật tên môn của 2 tài liệu'))
  await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 })
  await sleep(300)
  await check('5d. Esc đóng hộp thoại', !(await dialogOpen()))

  // ---- 6. Xóa môn ----
  await clickTestId('subject-delete', card('Cơ sở dữ liệu'))
  await sleep(300)
  await check('6a. Hộp thoại xác nhận xóa nêu tên môn', (await dialogText()).includes('“Cơ sở dữ liệu”'))
  await clickTestId('subject-confirm-delete', DIALOG)
  await sleep(700)
  await check('6b. Môn còn tài liệu → 409: báo lỗi trong hộp thoại, môn vẫn còn', (await js(`document.querySelector('[data-testid="subject-delete-error"]')?.textContent`))?.includes('Môn học còn tài liệu') && (await names()).includes('Cơ sở dữ liệu'))
  await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 })
  await sleep(300)
  await clickTestId('subject-delete', card('Lập trình web'))
  await sleep(300)
  await clickTestId('subject-confirm-delete', DIALOG)
  await sleep(800)
  await check('6c. Môn không có tài liệu → xóa được, danh sách cập nhật', !(await dialogOpen()) && JSON.stringify(await names()) === JSON.stringify(['Cơ sở dữ liệu', 'Giải tích 1']) && (await js(`document.querySelector('[data-testid="subject-notice"]')?.textContent`))?.includes('Đã xóa môn “Lập trình web”'))

  // ---- 7. Responsive ----
  await check('7a. Không tràn ngang ở 390px', (await overflowAt('list', 390)) <= 0)
  await check('7b. Không tràn ngang ở 1366px', (await overflowAt('list', 1366)) <= 0)

  // ---- 8. Gợi ý môn ở form tải tài liệu ----
  await go('/documents')
  await waitFor(`document.querySelector('#document-subject-options option') !== null`)
  const options = await js(`[...document.querySelectorAll('#document-subject-options option')].map((o) => o.value)`)
  await check('8. Form tải tài liệu gợi ý các môn trong "Môn học của tôi" và có liên kết tới trang môn học', options.includes('Cơ sở dữ liệu') && options.includes('Giải tích 1') && (await js(`[...document.querySelectorAll('a')].some((a) => new URL(a.href).pathname === '/subjects' && a.textContent.includes('Môn học của tôi'))`)), JSON.stringify(options))

  await go('/subjects')
  await waitFor(listReady)
  t0 = Date.now()
  await js(`[...${card('Cơ sở dữ liệu')}.querySelectorAll('a')].find((a) => a.textContent.includes('Xem tài liệu')).click()`)
  await sleep(1000)
  const docList = (await calls(t0, (l) => l.method === 'GET' && l.path === '/api/documents')).at(-1)
  await check('8b. Bấm "Xem tài liệu" → trang tài liệu gọi API lọc theo đúng môn', (await js('location.pathname')) === '/documents' && new URLSearchParams(docList?.query ?? docList?.search ?? '').get('subject') === 'Cơ sở dữ liệu', JSON.stringify(docList))
  await go('/subjects')
  await waitFor(listReady)

  // ---- 9. Rỗng / lỗi / thử lại ----
  await control({ subjectsList: 'empty' })
  await go('/subjects')
  await check('9a. Chưa có môn: trạng thái rỗng có nút "Thêm môn học"', (await js(`${PAGE}.innerText`)).includes('Bạn chưa có môn học nào'))
  await control({ subjectsList: { status: 500, body: { message: 'Lỗi' } } })
  await go('/subjects')
  await check('9b. Lỗi tải: thông báo lỗi và nút Thử lại', (await js(`${PAGE}.innerText`)).includes('Không tải được môn học'))
  await control({ subjectsList: 'normal' })
  await js(`[...${PAGE}.querySelectorAll('button')].find((b) => b.innerText.includes('Thử lại')).click()`)
  await check('9c. Thử lại → hiện danh sách', await waitFor(listReady))

  // ---- 10. Phân quyền ----
  await setRole('admin')
  await go('/subjects')
  await check('10. Admin mở /subjects bị chặn (không thấy trang môn học)', !(await js(`${PAGE} !== null`)), await js('location.pathname'))

  await check('11. Không có lỗi console / exception', consoleEntries.length === 0, JSON.stringify(consoleEntries.slice(0, 3)))
} catch (error) {
  results.push({ name: 'Lỗi chạy kịch bản', ok: false, detail: String(error?.stack ?? error) })
  console.log('LỖI chạy kịch bản', error)
} finally {
  const passed = results.filter((r) => r.ok).length
  console.log(`\nKết quả: ${passed}/${results.length} đạt`)
  writeFileSync(join(outDir, 'e2e-s14-subjects-results.json'), JSON.stringify({ passed, total: results.length, results, console: consoleEntries }, null, 2))
  ws.close()
  chrome.kill()
  process.exit(passed === results.length ? 0 : 1)
}
