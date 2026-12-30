import { expect, test } from '@playwright/test'

const orders = '/admin/resources/orders'
const errors: string[] = []

test.beforeEach(({ page }) => {
  errors.length = 0
  page.on('pageerror', error => errors.push(error.message))
  page.on('console', message => {
    if (message.type() === 'error') errors.push(message.text())
  })
})

test.afterEach(() => {
  expect(errors).toEqual([])
})

test('loads dashboard metrics and the rich text editor on demand', async ({ page }) => {
  await page.goto('/admin')
  await expect(page.getByRole('heading', { name: 'Metrics', exact: true })).toBeVisible()
  await expect(page.getByText('Total', { exact: true })).toBeVisible()
  await page.goto(orders + '/create')
  const editor = page.locator('[contenteditable="true"]')
  await expect(editor).toBeVisible()
  await editor.fill('Local notes')
  await expect(editor).toHaveText('Local notes')
})

test('server errors are shown on create and edit in a standalone host', async ({ page }) => {
  let path = '/create'
  for (const submit of ['Create record', 'Save changes']) {
    await page.goto(orders + path)
    const name = page.getByRole('textbox', { name: 'Name' })
    await name.fill('reserved')
    await page.getByRole('textbox', { name: 'Order date' }).fill('2026-12-02')
    await page.getByRole('button', { name: submit }).click()
    await expect(page.getByText('Name reserved by closure.')).toBeVisible()
    await expect(name).toHaveValue('reserved')
    await name.fill('Browser-' + submit)
    await page.getByRole('button', { name: submit }).click()
    await expect(page.getByText('Browser-' + submit, { exact: true })).toBeVisible()
    path = new URL(page.url()).pathname.slice(orders.length) + '/edit'
  }
})

test('selecting zero and clearing a select preserves the other filters', async ({ page }) => {
  await page.goto(orders + '?filters[period][start]=2026-12-01&filters[period][end]=2026-12-02&search=Order')
  const state = page.getByRole('combobox', { name: 'State' })
  await expect(page.getByRole('cell', { name: 'Order-1', exact: true })).toBeVisible()
  await state.click()
  await page.getByRole('option', { name: 'Draft' }).click()
  await expect(page).toHaveURL(url => url.searchParams.get('filters[state]') === '0')
  await expect(page.getByRole('cell', { name: 'Order-0', exact: true })).toBeVisible()
  await expect(page.getByRole('cell', { name: 'Order-1', exact: true })).toHaveCount(0)
  await state.click()
  await page.getByRole('option', { name: 'All', exact: true }).click()
  await expect(page.getByRole('cell', { name: 'Order-1', exact: true })).toBeVisible()
  const query = new URL(page.url()).searchParams
  expect(query.has('filters[state]')).toBe(false)
  expect(query.get('filters[period][start]')).toBe('2026-12-01')
  expect(query.get('search')).toBe('Order')
})

test('generated read-only rows expose only authorized detail navigation', async ({ page }) => {
  await page.goto('/admin/resources/history')
  await expect(page.getByRole('button', { name: /^(Edit|Delete|Create)$/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'View', exact: true }).first().click()
  await expect(page).toHaveURL(/\/history\/\d+$/)
  await expect(page.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0)
})

test.describe('mobile Russian panel', () => {
  test.use({ viewport: { width: 390, height: 844 }, locale: 'ru-RU', hasTouch: true })

  test('localizes panel feedback and preserves host validation messages', async ({ page }) => {
    await page.goto(orders + '/1/edit')
    await page.getByRole('textbox', { name: 'Name' }).fill('reserved')
    await page.getByRole('button', { name: 'Сохранить изменения' }).click()
    await expect(page.getByText('Name reserved by closure.')).toBeVisible()
    await expect(page.getByText('Не удалось сохранить форму. Проверьте выделенные поля.', { exact: true })).toBeVisible()
  })

  test('long values wrap and every action can be tapped', async ({ page }, testInfo) => {
    await page.goto(orders)
    await expect(page.getByRole('button', { name: 'Создать', exact: true })).toBeVisible()
    const row = page.locator('tbody tr').first()
    const value = row.getByText('REFERENCE-123456789-ABCDEFGHIJKLMNOP', { exact: true })
    await expect(value).toBeVisible()
    await page.screenshot({ path: testInfo.outputPath('mobile.png') })
    expect(await value.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    for (const name of ['Просмотреть', 'Редактировать', 'Удалить', 'History']) {
      const button = row.getByRole('button', { name, exact: true })
      await expect(button.locator('svg, .iconify').first()).toBeVisible()
      await button.tap({ trial: true })
      const box = await button.boundingBox()
      expect(box!.width).toBeGreaterThanOrEqual(44)
      expect(box!.x + box!.width).toBeLessThanOrEqual(390)
    }
    await row.getByRole('button', { name: 'Удалить' }).tap()
    await page.getByRole('button', { name: 'Отмена' }).tap()
    await row.getByRole('button', { name: 'History' }).tap()
    await expect(page).toHaveURL(/\/history$/)
  })
})
