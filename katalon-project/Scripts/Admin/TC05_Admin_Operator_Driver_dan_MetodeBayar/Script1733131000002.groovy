import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def sendApi = { String method, String path, String jsonBody = null, String token = null ->
    RequestObject req = new RequestObject(path)
    req.setRestUrl(GlobalVariable.apiUrl + path)
    req.setRestRequestMethod(method)
    def headers = [new TestObjectProperty('Accept', ConditionType.EQUALS, 'application/json')]
    if (jsonBody != null) {
        headers.add(new TestObjectProperty('Content-Type', ConditionType.EQUALS, 'application/json'))
        req.setBodyContent(new HttpTextBodyContent(jsonBody, 'UTF-8', 'application/json'))
    }
    if (token) {
        headers.add(new TestObjectProperty('Authorization', ConditionType.EQUALS, "Bearer ${token}"))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()
String admToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.adminEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
String uniq = String.valueOf(System.currentTimeMillis()).substring(7)

// 1. Tambah Operator baru (#14), Assign (#15), Nonaktif/Aktif (#16)
String opEmail = "opkat${uniq}@ops.ac.id"
def opRes = sendApi('POST', '/operations/operators', """{"nama_lengkap":"Op Katalon ${uniq}","email":"${opEmail}","password":"Password123","nomor_telepon":"08151234${uniq}"}""", admToken)
WS.verifyResponseStatusCode(opRes, 201)
String opId = slurper.parseText(opRes.getResponseText()).data.id_user

WS.verifyResponseStatusCode(sendApi('PUT', "/operations/operators/${opId}/status", '{"status_akun":"Nonaktif"}', admToken), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/login', """{"email":"${opEmail}","password":"Password123"}"""), 401)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/operators/${opId}/status", '{"status_akun":"Aktif"}', admToken), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/login', """{"email":"${opEmail}","password":"Password123"}"""), 200)

// 2. Kelola Driver (#17, #18, #19): Daftar, Detail, Nonaktif -> tolak login, Aktif -> bisa login
String drvEmail = "drvkat${uniq}@test.com"
WS.verifyResponseStatusCode(sendApi('POST', '/register', """{"name":"Driver Kat","email":"${drvEmail}","password":"Password123","nomor_telepon":"08121234${uniq}","alamat":"Jl. Kat","tanggal_lahir":"1998-03-03"}"""), 201)
def drvList = slurper.parseText(sendApi('GET', '/operations/drivers', null, admToken).getResponseText()).data
String drvId = drvList.find { it.email == drvEmail }.id_user

WS.verifyResponseStatusCode(sendApi('GET', "/operations/drivers/${drvId}", null, admToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/drivers/${drvId}/status", '{"status_akun":"Nonaktif","alasan":"Uji nonaktif Katalon."}', admToken), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/login', """{"email":"${drvEmail}","password":"Password123"}"""), 401)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/drivers/${drvId}/status", '{"status_akun":"Aktif","alasan":"Aktifkan kembali."}', admToken), 200)
String drvToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${drvEmail}","password":"Password123"}""").getResponseText()).token

// 3. Metode Pembayaran (#20-#23): Tambah, Ubah, Nonaktifkan -> tidak muncul di /topup/methods
String mName = "KatPay ${uniq}"
def pmRes = sendApi('POST', '/operations/payment-methods', """{"nama_metode":"${mName}","tipe_metode":"ewallet","biaya_layanan":500,"status_metode":"Aktif"}""", admToken)
WS.verifyResponseStatusCode(pmRes, 201)
int pmId = slurper.parseText(pmRes.getResponseText()).data.id_metode

WS.verifyResponseStatusCode(sendApi('PUT', "/operations/payment-methods/${pmId}", '{"biaya_layanan":750,"alasan":"Sesuaikan biaya."}', admToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/payment-methods/${pmId}/status", '{"status_metode":"Nonaktif","alasan":"Nonaktifkan metode uji."}', admToken), 200)

def drvMethods = slurper.parseText(sendApi('GET', '/topup/methods', null, drvToken).getResponseText()).data.methods
assert !drvMethods.any { it.id == pmId } : 'Metode pembayaran nonaktif tidak boleh tampil di Top Up Driver'
