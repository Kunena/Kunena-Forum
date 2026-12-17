package joomlasql.script;

import com.intellij.lang.Language;
import com.intellij.openapi.project.Project;
import com.intellij.openapi.util.Key;
import com.intellij.openapi.vfs.VirtualFile;
import com.intellij.psi.LanguageSubstitutor;

import java.io.IOException;
import java.nio.charset.StandardCharsets;

/** Turns a .sql file of the disk that uses #__ table names into a Joomla SQL script. */
public final class ScriptLanguageSubstitutor extends LanguageSubstitutor {

    private static final long MAX_SIZE = 4L * 1024 * 1024;
    private static final Key<Long> CHECKED_STAMP = Key.create("joomla.sql.script.stamp");
    private static final Key<Boolean> IS_SCRIPT = Key.create("joomla.sql.script");

    @Override
    public Language getLanguage(VirtualFile file, Project project) {
        return isJoomlaScript(file) ? JoomlaSqlLanguage.INSTANCE : null;
    }

    static boolean isJoomlaScript(VirtualFile file) {
        if (!file.isInLocalFileSystem() || file.isDirectory() || file.getLength() > MAX_SIZE
            || !"sql".equalsIgnoreCase(file.getExtension())) {
            return false;
        }

        Long stamp = file.getUserData(CHECKED_STAMP);

        if (stamp != null && stamp == file.getModificationStamp()) {
            return Boolean.TRUE.equals(file.getUserData(IS_SCRIPT));
        }

        boolean script;

        try {
            script = new String(file.contentsToByteArray(), StandardCharsets.UTF_8).contains("#__");
        } catch (IOException e) {
            script = false;
        }

        file.putUserData(IS_SCRIPT, script);
        file.putUserData(CHECKED_STAMP, file.getModificationStamp());

        return script;
    }
}
