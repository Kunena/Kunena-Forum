package joomlasql;

import com.intellij.ide.plugins.IdeaPluginDescriptor;
import com.intellij.ide.plugins.PluginManagerCore;
import com.intellij.ide.util.PropertiesComponent;
import com.intellij.openapi.extensions.PluginId;
import com.intellij.openapi.project.Project;
import com.intellij.openapi.util.Key;
import com.intellij.openapi.vfs.LocalFileSystem;
import com.intellij.openapi.vfs.VfsUtilCore;
import com.intellij.openapi.vfs.VirtualFile;
import com.intellij.psi.PsiElement;
import com.jetbrains.php.PhpIndex;
import com.jetbrains.php.lang.psi.elements.Field;
import com.jetbrains.php.lang.psi.elements.PhpClass;
import com.jetbrains.php.lang.psi.elements.StringLiteralExpression;

import java.io.IOException;
import java.lang.reflect.Method;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * The table prefix that replaces #__: the override of the project, else the $dbprefix of the configuration.php that
 * the Joomla! plugin is set to, else the $dbprefix of a JConfig class in the project, else jos_.
 */
public final class TablePrefix {

    static final String OVERRIDE_KEY = "joomla.querybuilder.sql.prefix";

    private static final String DEFAULT = "jos_";
    private static final Pattern DBPREFIX = Pattern.compile("\\$dbprefix\\s*=\\s*['\"]([^'\"]*)['\"]");
    private static final Key<Cached> CACHE = Key.create("joomla.querybuilder.sql.prefix.cache");

    private record Cached(String path, long stamp, String prefix) {
    }

    private TablePrefix() {
    }

    public static String of(Project project) {
        String override = PropertiesComponent.getInstance(project).getValue(OVERRIDE_KEY);

        if (override != null && !override.isBlank()) {
            return override.trim();
        }

        String fromConfiguration = fromJoomlaConfiguration(project);

        if (fromConfiguration != null) {
            return fromConfiguration;
        }

        String fromIndex = fromJConfig(project);

        return fromIndex != null ? fromIndex : DEFAULT;
    }

    private static String fromJoomlaConfiguration(Project project) {
        String path = joomlaConfigPath(project);

        if (path == null || path.isBlank()) {
            return null;
        }

        VirtualFile file = LocalFileSystem.getInstance().findFileByPath(path.replace('\\', '/'));

        if (file == null) {
            return null;
        }

        Cached cached = project.getUserData(CACHE);

        if (cached != null && cached.path().equals(path) && cached.stamp() == file.getModificationStamp()) {
            return cached.prefix();
        }

        String prefix = null;

        try {
            Matcher matcher = DBPREFIX.matcher(VfsUtilCore.loadText(file));

            if (matcher.find()) {
                prefix = matcher.group(1);
            }
        } catch (IOException ignored) {
            // Unreadable: fall back to the index.
        }

        project.putUserData(CACHE, new Cached(path, file.getModificationStamp(), prefix));

        return prefix;
    }

    /** The configuration.php set in Settings | PHP | Frameworks | Joomla!, read from the plugin's own service. */
    private static String joomlaConfigPath(Project project) {
        try {
            IdeaPluginDescriptor joomla = PluginManagerCore.getPlugin(PluginId.getId("com.jetbrains.php.joomla"));

            if (joomla == null || joomla.getPluginClassLoader() == null) {
                return null;
            }

            Class<?> serviceClass = Class.forName(
                "com.jetbrains.php.joomla.settings.JoomlaDataService", false, joomla.getPluginClassLoader());
            Object service = project.getService(serviceClass);

            if (service == null) {
                return null;
            }

            Object path = call(service, "getJoomlaConfigPath");

            if (path == null) {
                Object state = call(service, "getState");
                path = state == null ? null : call(state, "getJoomlaConfigPath");
            }

            return path instanceof String string ? string : null;
        } catch (ClassNotFoundException | RuntimeException | LinkageError e) {
            return null;
        }
    }

    private static Object call(Object target, String name) {
        try {
            Method method = target.getClass().getMethod(name);

            return method.invoke(target);
        } catch (ReflectiveOperationException e) {
            return null;
        }
    }

    private static String fromJConfig(Project project) {
        for (PhpClass config : PhpIndex.getInstance(project).getClassesByFQN("\\JConfig")) {
            Field field = config.findFieldByName("dbprefix", false);
            PsiElement value = field == null ? null : field.getDefaultValue();

            if (value instanceof StringLiteralExpression literal) {
                return literal.getContents();
            }
        }

        return null;
    }
}
