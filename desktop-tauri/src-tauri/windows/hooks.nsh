; TAS-3610: مثبّت نسخة Tauri في ويندوز.
; 1) نسخة Electron (1.2.x) مثبتة لهذا المستخدم تُزال بصمت قبل التثبيت. إعداداتها وفواتيرها في %APPDATA%\LFEEN POS تبقى
;    (مثبّت Electron لا يحذف بيانات التطبيق)، ويقرؤها التطبيق الجديد عند أول تشغيل (migrate.rs).
; 2) بعد التحديث الصامت (/S --force-run، من نسخة Electron أو من التطبيق نفسه) يُفتح التطبيق من جديد.
; معرّف Electron = UUID v5 لـ com.roydigi.lfeen.pos (electron-builder)

!define LFEEN_ELECTRON_GUID "01d7f28d-dd24-56c8-8c67-ea7ba897ddab"

!macro NSIS_HOOK_PREINSTALL
  ReadRegStr $R0 HKCU "Software\Microsoft\Windows\CurrentVersion\Uninstall\${LFEEN_ELECTRON_GUID}" "QuietUninstallString"
  StrCmp $R0 "" 0 lfeen_found
  ReadRegStr $R0 HKCU "Software\Microsoft\Windows\CurrentVersion\Uninstall\{${LFEEN_ELECTRON_GUID}}" "QuietUninstallString"
  StrCmp $R0 "" lfeen_done
  lfeen_found:
    ReadRegStr $R1 HKCU "Software\${LFEEN_ELECTRON_GUID}" "InstallLocation"
    ExecWait '$R0'
    ; مُزيل electron-builder ينسخ نفسه ويعود فورًا: يُنتظر حتى يختفي ملف التطبيق القديم (30 ثانية بحد أقصى)
    StrCmp $R1 "" lfeen_done
    StrCpy $R2 0
    lfeen_wait:
      IfFileExists "$R1\LFEEN POS.exe" 0 lfeen_done
      IntOp $R2 $R2 + 1
      IntCmp $R2 60 lfeen_done
      Sleep 500
      Goto lfeen_wait
  lfeen_done:
!macroend

!macro NSIS_HOOK_POSTINSTALL
  ${GetParameters} $R0
  ClearErrors
  ${GetOptions} $R0 "--force-run" $R1
  IfErrors lfeen_no_run
    Exec '"$INSTDIR\${MAINBINARYNAME}.exe"'
  lfeen_no_run:
!macroend
