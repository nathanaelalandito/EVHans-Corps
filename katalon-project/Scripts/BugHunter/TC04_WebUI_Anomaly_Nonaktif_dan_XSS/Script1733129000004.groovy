import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.TestObject
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import internal.GlobalVariable as GlobalVariable

def byCss(String css) {
    TestObject to = new TestObject(css)
    to.addProperty('css', ConditionType.EQUALS, css)
    return to
}

def byXpath(String xp) {
    TestObject to = new TestObject(xp)
    to.addProperty('xpath', ConditionType.EQUALS, xp)
    return to
}

WebUI.openBrowser('')
WebUI.maximizeWindow()
WebUI.navigateToUrl(GlobalVariable.baseUrl)

// 1. Login dengan akun berstatus Nonaktif (Excel Driver #3)
WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.setText(byCss('#welcome-email'), 'agus.driver@ac.id')
WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byCss('.welcome-alert'), 10)
WebUI.verifyElementPresent(byCss('#welcome-email'), 5)

// 2. Uji validasi form Registrasi (email sudah terdaftar & password lemah) - Excel Driver #8, #9
WebUI.click(byXpath("//button[contains(., 'Buat akun')]"))
WebUI.waitForElementVisible(byCss('input[name="name"]'), 10)
WebUI.setText(byCss('input[name="name"]'), 'Uji Anomali')
WebUI.setText(byCss('input[name="email"]'), GlobalVariable.driverEmail)
WebUI.setText(byCss('input[name="password"]'), '12345')
WebUI.setText(byCss('input[name="nomor_telepon"]'), '081234567890')
WebUI.setText(byCss('input[name="alamat"]'), 'Jl. Uji')
WebUI.setText(byCss('input[name="tanggal_lahir"]'), '1998-01-01')
WebUI.click(byCss('button.btn-submit'))
WebUI.waitForElementVisible(byCss('.error-text'), 10)

// Kembali ke Welcome lalu login sebagai Driver valid dan uji XSS di Kelola Kendaraan
WebUI.click(byCss('button.btn-back'))
WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.setText(byCss('#welcome-email'), GlobalVariable.driverEmail)
WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byCss('.home-vehicle-add-link'), 15)
WebUI.click(byCss('.home-vehicle-add-link'))
WebUI.waitForElementVisible(byXpath("//button[contains(., 'Tambah Kendaraan')]"), 10)
WebUI.click(byXpath("//button[contains(., 'Tambah Kendaraan')]"))

String uniquePlate = 'B ' + (1000 + (System.currentTimeMillis() % 8999)) + ' XS'
WebUI.waitForElementVisible(byCss('input[placeholder="Hyundai"]'), 10)
WebUI.setText(byCss('input[placeholder="Hyundai"]'), '<script>alert(1)</script>')
WebUI.setText(byCss('input[placeholder="Ioniq 5"]'), 'TestXSS')
WebUI.setText(byCss('input[placeholder="B 1234 EV"]'), uniquePlate)
WebUI.click(byCss('button.kk-btn-primary[type="submit"]'))

// Pastikan tidak ada alert XSS yang muncul dan teks di-escape sebagai teks biasa
WebUI.verifyAlertNotPresent(3)
WebUI.waitForElementVisible(byXpath("//*[contains(text(), '<script>alert(1)</script>')]"), 10)

// Hapus kendaraan uji XSS
WebUI.click(byCss('button[aria-label*="TestXSS"]'))
WebUI.waitForElementVisible(byCss('button.kk-btn-danger'), 10)
WebUI.click(byCss('button.kk-btn-danger'))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'Kendaraan berhasil dihapus')]"), 10)

WebUI.closeBrowser()
